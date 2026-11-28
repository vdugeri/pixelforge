<?php

declare(strict_types=1);

namespace App\Domain\Generation\Services;

use App\Domain\Billing\Services\BillingService;
use App\Domain\Generation\Actions\ApplyStatusTransition;
use App\Domain\Generation\Actions\EstimateGenerationCost;
use App\Domain\Generation\Data\CostEstimate;
use App\Domain\Generation\Data\GenerationInput;
use App\Domain\Generation\Enums\GenerationStatus;
use App\Domain\Generation\Exceptions\OrphanedGenerationException;
use App\Domain\Generation\Jobs\SubmitGenerationJob;
use App\Domain\Generation\Models\Generation;
use App\Domain\Generation\Repositories\GenerationRepository;
use App\Domain\Identity\Models\User;
use App\Domain\Pixelforge\Client\PixelforgeClient;
use App\Domain\Pixelforge\Data\ProviderGeneration;
use App\Domain\Pixelforge\Data\ProviderRates;
use App\Domain\Pixelforge\Exceptions\PricingUnavailableException;
use App\Domain\Pixelforge\Pricing\CostCalculator;
use App\Domain\Pixelforge\Pricing\PricingService;
use App\Support\Logging\LogContext;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final class GenerationService
{
    public const WATCHDOG_FAILURE_CODE = 'provider_timeout';

    private const SETTLED = 'settled';

    private const STILL_ACTIVE = 'still_active';

    private const UNVERIFIED = 'unverified';

    /**
     * Bounds provider calls per scheduler tick so the sweep stays well inside
     * the queue worker's job timeout and the shared request budget.
     */
    private const MAX_VERIFICATIONS_PER_RUN = 10;

    public function __construct(
        private readonly GenerationRepository $generations,
        private readonly PricingService $pricing,
        private readonly EstimateGenerationCost $estimateCost,
        private readonly ApplyStatusTransition $transition,
        private readonly CostCalculator $calculator,
        private readonly BillingService $billing,
        private readonly PixelforgeClient $client,
    ) {}

    public function estimate(GenerationInput $input): CostEstimate
    {
        $pricing = $this->pricing->current();

        if ($pricing === null) {
            throw new PricingUnavailableException;
        }

        $estimate = ($this->estimateCost)($input, $pricing);

        Log::debug('generation.estimate', [
            'event' => 'generation.estimate',
            'size' => $input->size,
            'quality' => $input->quality,
            'reference_count' => $input->referenceCount(),
            'prompt_length' => $input->promptCharacters(),
            ...$estimate->tokens->toArray(),
            'estimated_provider_cost_nano_usd' => $estimate->providerCost->value,
            'estimated_user_cost_nano_usd' => $estimate->userPrice->value,
        ]);

        return $estimate;
    }

    /**
     * Price range for each quality at the input's size, prompt and references,
     * so the UI can show what each choice costs before the user picks one.
     *
     * @return array<string, array{min_user_cost_nano_usd: int, max_user_cost_nano_usd: int}>
     *
     * @throws PricingUnavailableException
     */
    public function estimateOptions(GenerationInput $input): array
    {
        $pricing = $this->pricing->current();

        if ($pricing === null) {
            throw new PricingUnavailableException;
        }

        $options = [];

        foreach ((array) config('generation.qualities', []) as $quality) {
            $variant = new GenerationInput($input->prompt, $input->size, (string) $quality, $input->referenceImageUrls);

            try {
                $options[(string) $quality] = [
                    'min_user_cost_nano_usd' => $this->estimateCost->minimum($variant, $pricing)->value,
                    'max_user_cost_nano_usd' => ($this->estimateCost)($variant, $pricing)->userPrice->value,
                ];
            } catch (\InvalidArgumentException) {
                // The provider's rate card has no entry for this combination.
                continue;
            }
        }

        return $options;
    }

    public function request(User $user, GenerationInput $input): Generation
    {
        $estimate = $this->estimate($input);

        $generation = DB::transaction(function () use ($user, $input, $estimate): Generation {
            $generation = $this->generations->create(
                $user->getKey(),
                $input,
                $estimate->providerCost,
                $estimate->userPrice,
            );

            $this->billing->holdForGeneration($generation, $estimate->userPrice);

            return $generation;
        });

        LogContext::withGeneration($generation->getKey(), $generation->reference);

        Log::info('generation.created', [
            'event' => 'generation.created',
            'user_id' => $user->getKey(),
            'generation_id' => $generation->getKey(),
            'reference' => $generation->reference,
            'size' => $generation->size,
            'quality' => $generation->quality,
            'reference_count' => $input->referenceCount(),
            'prompt_length' => $input->promptCharacters(),
            'estimated_provider_cost_nano_usd' => $generation->estimated_provider_cost_nano_usd,
            'estimated_user_cost_nano_usd' => $generation->estimated_user_cost_nano_usd,
        ]);

        SubmitGenerationJob::dispatch($generation->getKey())
            ->onQueue((string) config('pixelforge.queues.default', 'default'));

        return $generation;
    }

    public function find(int $id): ?Generation
    {
        return $this->generations->find($id);
    }

    public function findForUser(int $userId, int $id): ?Generation
    {
        return $this->generations->findForUser($userId, $id);
    }

    public function listForUser(int $userId, ?int $perPage = null): LengthAwarePaginator
    {
        return $this->generations->paginateForUser($userId, $perPage ?? (int) config('generation.per_page', 15));
    }

    public function hasActiveForUser(int $userId): bool
    {
        return $this->generations->hasActiveForUser($userId);
    }

    /**
     * Applies a provider result (webhook or poll) through the shared,
     * forward-only transition guard. Idempotent and safe to call twice.
     *
     * @throws OrphanedGenerationException
     */
    public function applyProviderResult(ProviderGeneration $provider, ?string $reference = null): Generation
    {
        $previousStatus = null;

        $generation = DB::transaction(function () use ($provider, $reference, &$previousStatus): Generation {
            $generation = $this->resolveLocked($reference, $provider->id);

            if ($generation === null) {
                throw new OrphanedGenerationException($reference, $provider->id);
            }

            if ($generation->provider_generation_id === null) {
                $generation->provider_generation_id = $provider->id;
            } elseif ($generation->provider_generation_id !== $provider->id) {
                // Same reference, different provider generation: this result
                // belongs to something else. Applying it could settle (and
                // charge) this generation with another generation's usage.
                Log::warning('generation.provider_id_conflict', [
                    'event' => 'generation.provider_id_conflict',
                    'generation_id' => $generation->getKey(),
                    'reference' => $generation->reference,
                    'provider_generation_id' => $generation->provider_generation_id,
                    'incoming_provider_generation_id' => $provider->id,
                    'outcome' => 'ignored',
                ]);

                return $generation;
            }

            if ($generation->provider_rates === null && $provider->rates !== null) {
                $generation->provider_rates = $provider->rates->toArray();
            }

            $generation->submitted_at ??= $provider->createdAt ?? now();

            if ($provider->startedAt !== null) {
                $generation->provider_started_at ??= $provider->startedAt;
            }

            $incoming = GenerationStatus::tryFrom($provider->status);

            if ($incoming === null) {
                Log::warning('generation.unknown_provider_status', [
                    'event' => 'generation.unknown_provider_status',
                    'generation_id' => $generation->getKey(),
                    'provider_status' => $provider->status,
                ]);

                $this->generations->save($generation);

                return $generation;
            }

            $previousStatus = $generation->status;
            $next = ($this->transition)($generation->status, $incoming);

            if ($next === null && $incoming === GenerationStatus::Succeeded && $this->failedByWatchdog($generation)) {
                // We gave up on this generation but the provider finished it
                // and bills us for it. Honour the result instead of eating the
                // cost; the watchdog's own failure code is the only one reversed.
                $next = GenerationStatus::Succeeded;

                Log::warning('generation.recovered_after_timeout', [
                    'event' => 'generation.recovered_after_timeout',
                    'generation_id' => $generation->getKey(),
                    'reference' => $generation->reference,
                    'provider_generation_id' => $provider->id,
                ]);
            }

            if ($next === null) {
                if ($incoming->isTerminal() && $generation->status->isTerminal() && $incoming !== $generation->status) {
                    Log::warning('generation.status_conflict', [
                        'event' => 'generation.status_conflict',
                        'generation_id' => $generation->getKey(),
                        'reference' => $generation->reference,
                        'provider_generation_id' => $provider->id,
                        'current_status' => $generation->status->value,
                        'incoming_status' => $incoming->value,
                    ]);
                }

                $this->generations->save($generation);

                return $generation;
            }

            $generation->status = $next;

            if ($next === GenerationStatus::Succeeded) {
                $this->applySuccess($generation, $provider);
            } elseif ($next === GenerationStatus::Failed) {
                $this->applyFailure($generation, $provider);
            }

            $this->generations->save($generation);

            if ($next === GenerationStatus::Succeeded) {
                $this->billing->settleGeneration($generation);
            } elseif ($next === GenerationStatus::Failed) {
                $this->billing->releaseGeneration($generation);
            }

            return $generation;
        });

        if ($previousStatus !== null && $previousStatus !== $generation->status) {
            $this->logTerminalState($generation, $previousStatus);
        }

        return $generation;
    }

    public function markFailed(int $generationId, string $code, string $message): void
    {
        $generation = DB::transaction(function () use ($generationId, $code, $message): ?Generation {
            $generation = $this->generations->lockById($generationId);

            if ($generation === null) {
                return null;
            }

            $next = ($this->transition)($generation->status, GenerationStatus::Failed);

            if ($next === null) {
                return null;
            }

            $generation->status = GenerationStatus::Failed;
            $generation->actual_provider_cost_nano_usd = 0;
            $generation->actual_user_cost_nano_usd = 0;
            $generation->failure_code = $code;
            $generation->failure_message = $message;
            $generation->completed_at ??= now();
            $this->generations->save($generation);

            $this->billing->releaseGeneration($generation);

            return $generation;
        });

        if ($generation !== null) {
            Log::warning('generation.failed', [
                'event' => 'generation.failed',
                'generation_id' => $generation->getKey(),
                'reference' => $generation->reference,
                'error_code' => $code,
                'actual_user_cost_nano_usd' => 0,
            ]);
        }
    }

    public function recordSubmitAttempt(int $generationId): int
    {
        return $this->generations->incrementSubmitAttempts($generationId);
    }

    /**
     * Fails generations that have been active too long, after asking the
     * provider one last time. Rows the provider already finished are settled
     * instead; rows we cannot verify are left alone until the hard timeout, so
     * a provider outage does not turn paid work into free failures.
     */
    public function expireStale(CarbonInterface $before): int
    {
        $hardBefore = now()->subMinutes((int) config('generation.hard_timeout_minutes', 60));
        $verificationsLeft = self::MAX_VERIFICATIONS_PER_RUN;
        $expired = 0;

        foreach ($this->generations->activeOlderThan($before) as $generation) {
            if ($generation->provider_generation_id !== null) {
                $outcome = $verificationsLeft > 0
                    ? $this->verifyWithProvider($generation)
                    : self::UNVERIFIED;

                if ($verificationsLeft > 0) {
                    $verificationsLeft--;
                }

                if ($outcome === self::SETTLED) {
                    continue;
                }

                if ($outcome === self::UNVERIFIED && $generation->created_at->greaterThan($hardBefore)) {
                    continue;
                }
            }

            $this->markFailed(
                $generation->getKey(),
                self::WATCHDOG_FAILURE_CODE,
                'The provider did not finish this generation in time. You were not charged.',
            );

            $expired++;
        }

        return $expired;
    }

    /**
     * @return self::SETTLED|self::STILL_ACTIVE|self::UNVERIFIED
     */
    private function verifyWithProvider(Generation $generation): string
    {
        try {
            $provider = $this->client->getGeneration((string) $generation->provider_generation_id);
            $updated = $this->applyProviderResult($provider, $generation->reference);
        } catch (Throwable $exception) {
            Log::warning('generation.watchdog_unverified', [
                'event' => 'generation.watchdog_unverified',
                'generation_id' => $generation->getKey(),
                'reference' => $generation->reference,
                'exception_class' => $exception::class,
            ]);

            return self::UNVERIFIED;
        }

        return $updated->status->isTerminal() ? self::SETTLED : self::STILL_ACTIVE;
    }

    private function failedByWatchdog(Generation $generation): bool
    {
        return $generation->status === GenerationStatus::Failed
            && $generation->failure_code === self::WATCHDOG_FAILURE_CODE;
    }

    private function resolveLocked(?string $reference, string $providerGenerationId): ?Generation
    {
        if ($reference !== null && $reference !== '') {
            $generation = $this->generations->lockByReference($reference);

            if ($generation !== null) {
                return $generation;
            }
        }

        return $this->generations->lockByProviderId($providerGenerationId);
    }

    private function applySuccess(Generation $generation, ProviderGeneration $provider): void
    {
        $usage = $provider->usage;
        $rates = $generation->provider_rates ?? $provider->rates?->toArray();

        if ($rates === null) {
            // Defensive fallback: webhooks normally include fixed rates. Use the
            // last cached pricing without doing HTTP inside the row lock.
            $rates = $this->pricing->lastGood()?->rates;

            Log::warning('generation.rates_missing', [
                'event' => 'generation.rates_missing',
                'generation_id' => $generation->getKey(),
                'fallback' => $rates !== null,
            ]);
        }

        if ($usage === null || $rates === null) {
            Log::warning('generation.usage_missing', [
                'event' => 'generation.usage_missing',
                'generation_id' => $generation->getKey(),
                'has_usage' => $usage !== null,
                'has_rates' => $rates !== null,
            ]);

            // Roll back the transition so a malformed result is retried rather
            // than producing a free succeeded generation.
            throw new \RuntimeException('Cannot settle a succeeded generation without usage and rates.');
        }

        $providerCost = $this->calculator->providerCostFromUsage($usage, ProviderRates::fromArray($rates));
        $userCost = $this->calculator->userPrice($providerCost);

        $generation->actual_provider_cost_nano_usd = $providerCost->value;
        $generation->actual_user_cost_nano_usd = $userCost->value;
        $generation->input_text_tokens = $usage->inputTextTokens;
        $generation->input_image_tokens = $usage->inputImageTokens;
        $generation->output_tokens = $usage->outputTokens;
        $generation->reasoning_tokens = $usage->reasoningTokens;
        $generation->total_tokens = $usage->totalTokens;
        $generation->image_url = $provider->imageUrl;
        $generation->image_url_expires_at = $provider->imageUrlExpiresAt;
        $generation->completed_at = $provider->completedAt ?? now();
        $generation->failure_code = null;
        $generation->failure_message = null;
    }

    private function applyFailure(Generation $generation, ProviderGeneration $provider): void
    {
        $generation->actual_provider_cost_nano_usd = 0;
        $generation->actual_user_cost_nano_usd = 0;
        $generation->failure_code = $provider->errorCode ?? 'generation_failed';
        $generation->failure_message = $provider->errorMessage ?? 'The provider could not generate this image. You were not charged.';
        $generation->completed_at = $provider->completedAt ?? now();
    }

    private function logTerminalState(Generation $generation, GenerationStatus $previousStatus): void
    {
        $fields = [
            'event' => 'generation.'.$generation->status->value,
            'generation_id' => $generation->getKey(),
            'reference' => $generation->reference,
            'provider_generation_id' => $generation->provider_generation_id,
            'previous_status' => $previousStatus->value,
            'status' => $generation->status->value,
        ];

        if ($generation->status === GenerationStatus::Succeeded) {
            Log::info('generation.succeeded', [
                ...$fields,
                'input_text_tokens' => $generation->input_text_tokens,
                'input_image_tokens' => $generation->input_image_tokens,
                'output_tokens' => $generation->output_tokens,
                'reasoning_tokens' => $generation->reasoning_tokens,
                'total_tokens' => $generation->total_tokens,
                'actual_provider_cost_nano_usd' => $generation->actual_provider_cost_nano_usd,
                'actual_user_cost_nano_usd' => $generation->actual_user_cost_nano_usd,
            ]);

            return;
        }

        Log::info('generation.failed', [
            ...$fields,
            'error_code' => $generation->failure_code,
            'actual_user_cost_nano_usd' => 0,
        ]);
    }
}
