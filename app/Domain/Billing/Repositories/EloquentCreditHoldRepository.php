<?php

declare(strict_types=1);

namespace App\Domain\Billing\Repositories;

use App\Domain\Billing\Enums\CreditHoldStatus;
use App\Domain\Billing\Models\CreditHold;
use App\Domain\Billing\ValueObjects\NanoUsd;

final class EloquentCreditHoldRepository implements CreditHoldRepository
{
    public function create(int $userId, int $generationId, NanoUsd $amount): CreditHold
    {
        return CreditHold::query()->create([
            'user_id' => $userId,
            'generation_id' => $generationId,
            'amount_nano_usd' => $amount->value,
            'status' => CreditHoldStatus::Active,
        ]);
    }

    public function activeForGeneration(int $generationId): ?CreditHold
    {
        return CreditHold::query()
            ->where('generation_id', $generationId)
            ->where('status', CreditHoldStatus::Active)
            ->first();
    }

    public function activeSumForUser(int $userId): NanoUsd
    {
        $sum = CreditHold::query()
            ->where('user_id', $userId)
            ->where('status', CreditHoldStatus::Active)
            ->sum('amount_nano_usd');

        return NanoUsd::fromNano((int) $sum);
    }

    public function save(CreditHold $hold): void
    {
        $hold->save();
    }
}
