<?php

declare(strict_types=1);

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Enums\CreditHoldStatus;
use App\Domain\Billing\Enums\LedgerEntryType;
use App\Domain\Billing\Exceptions\InsufficientCreditException;
use App\Domain\Billing\Models\LedgerEntry;
use App\Domain\Billing\Repositories\CreditHoldRepository;
use App\Domain\Billing\Repositories\LedgerRepository;
use App\Domain\Billing\ValueObjects\NanoUsd;
use App\Domain\Generation\Models\Generation;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Repositories\UserRepository;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class BillingService
{
    public function __construct(
        private readonly LedgerRepository $ledger,
        private readonly CreditHoldRepository $holds,
        private readonly UserRepository $users,
    ) {}

    public function enabled(): bool
    {
        return (bool) config('billing.enabled', true);
    }

    public function balance(User $user): NanoUsd
    {
        return NanoUsd::fromNano((int) $user->credit_balance_nano_usd);
    }

    public function available(User $user): NanoUsd
    {
        return $this->balance($user)->subtract($this->holds->activeSumForUser($user->getKey()));
    }

    public function grantWelcomeCredit(User $user): void
    {
        $credit = NanoUsd::fromNano((int) config('billing.welcome_credit_nano_usd', 0));

        if (! $this->enabled() || ! $credit->isPositive()) {
            return;
        }

        DB::transaction(function () use ($user, $credit): void {
            $locked = $this->users->lockById($user->getKey());

            if ($locked === null) {
                return;
            }

            $this->ledger->createOnce(
                $locked->getKey(),
                null,
                LedgerEntryType::CreditPurchase,
                $credit,
                'Welcome credit',
            );

            $locked->credit_balance_nano_usd = (int) $locked->credit_balance_nano_usd + $credit->value;
            $this->users->save($locked);

            $user->credit_balance_nano_usd = $locked->credit_balance_nano_usd;

            Log::info('credit.welcome_granted', [
                'event' => 'credit.welcome_granted',
                'user_id' => $locked->getKey(),
                'amount_nano_usd' => $credit->value,
            ]);
        });
    }

    public function purchase(User $user, NanoUsd $amount): LedgerEntry
    {
        return DB::transaction(function () use ($user, $amount): LedgerEntry {
            $locked = $this->users->lockById($user->getKey());

            if ($locked === null) {
                throw new \RuntimeException('User not found.');
            }

            $entry = $this->ledger->createOnce(
                $locked->getKey(),
                null,
                LedgerEntryType::CreditPurchase,
                $amount,
                'Credit purchase',
            );

            $locked->credit_balance_nano_usd = (int) $locked->credit_balance_nano_usd + $amount->value;
            $this->users->save($locked);

            $user->credit_balance_nano_usd = $locked->credit_balance_nano_usd;

            Log::info('credit.purchased', [
                'event' => 'credit.purchased',
                'user_id' => $locked->getKey(),
                'amount_nano_usd' => $amount->value,
                'balance_nano_usd' => $locked->credit_balance_nano_usd,
            ]);

            return $entry;
        });
    }

    /**
     * Reserves the estimated maximum price before a generation is submitted.
     */
    public function holdForGeneration(Generation $generation, NanoUsd $amount): void
    {
        if (! $this->enabled()) {
            return;
        }

        DB::transaction(function () use ($generation, $amount): void {
            $locked = $this->users->lockById($generation->user_id);

            if ($locked === null) {
                throw new \RuntimeException('User not found.');
            }

            $available = NanoUsd::fromNano((int) $locked->credit_balance_nano_usd)
                ->subtract($this->holds->activeSumForUser($locked->getKey()));

            if ($amount->value > $available->value) {
                throw new InsufficientCreditException($amount->value, max(0, $available->value));
            }

            $this->holds->create($locked->getKey(), $generation->getKey(), $amount);
        });
    }

    /**
     * Captures the hold and records the actual charge exactly once.
     */
    public function settleGeneration(Generation $generation): ?LedgerEntry
    {
        return DB::transaction(function () use ($generation): ?LedgerEntry {
            $locked = $this->users->lockById($generation->user_id);

            if ($locked === null) {
                return null;
            }

            $hold = $this->holds->activeForGeneration($generation->getKey());

            if ($hold !== null) {
                $hold->status = CreditHoldStatus::Captured;
                $this->holds->save($hold);
            }

            $amount = NanoUsd::fromNano((int) ($generation->actual_user_cost_nano_usd ?? 0));

            if (! $amount->isPositive()) {
                return null;
            }

            $entry = $this->ledger->createOnce(
                $locked->getKey(),
                $generation->getKey(),
                LedgerEntryType::GenerationCharge,
                $amount->negate(),
                "Generation #{$generation->getKey()}",
            );

            if ($entry === null || ! $entry->wasRecentlyCreated) {
                Log::warning('generation.charge_skipped', [
                    'event' => 'generation.charge_skipped',
                    'reason' => 'duplicate',
                    'generation_id' => $generation->getKey(),
                ]);

                return $entry;
            }

            if ($this->enabled()) {
                $locked->credit_balance_nano_usd = (int) $locked->credit_balance_nano_usd - $amount->value;
                $this->users->save($locked);

                if ((int) $locked->credit_balance_nano_usd < 0) {
                    Log::warning('credit.overdrawn', [
                        'event' => 'credit.overdrawn',
                        'user_id' => $locked->getKey(),
                        'generation_id' => $generation->getKey(),
                        'balance_nano_usd' => $locked->credit_balance_nano_usd,
                    ]);
                }
            }

            Log::info('generation.charged', [
                'event' => 'generation.charged',
                'user_id' => $locked->getKey(),
                'generation_id' => $generation->getKey(),
                'ledger_entry_id' => $entry->getKey(),
                'amount_nano_usd' => $amount->value,
            ]);

            return $entry;
        });
    }

    public function releaseGeneration(Generation $generation): void
    {
        if (! $this->enabled()) {
            return;
        }

        DB::transaction(function () use ($generation): void {
            $hold = $this->holds->activeForGeneration($generation->getKey());

            if ($hold === null) {
                return;
            }

            $hold->status = CreditHoldStatus::Released;
            $this->holds->save($hold);
        });
    }

    /**
     * @return Collection<int, LedgerEntry>
     */
    public function entries(User $user, int $limit = 50): Collection
    {
        return $this->ledger->listForUser($user->getKey(), $limit);
    }
}
