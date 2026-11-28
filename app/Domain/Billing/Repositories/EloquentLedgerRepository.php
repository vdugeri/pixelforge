<?php

declare(strict_types=1);

namespace App\Domain\Billing\Repositories;

use App\Domain\Billing\Enums\LedgerEntryType;
use App\Domain\Billing\Models\LedgerEntry;
use App\Domain\Billing\ValueObjects\NanoUsd;
use Illuminate\Support\Collection;

final class EloquentLedgerRepository implements LedgerRepository
{
    public function createOnce(
        int $userId,
        ?int $generationId,
        LedgerEntryType $type,
        NanoUsd $amount,
        string $description,
    ): ?LedgerEntry {
        if ($generationId !== null) {
            $existing = LedgerEntry::query()->where('generation_id', $generationId)->first();

            if ($existing !== null) {
                return $existing;
            }
        }

        return LedgerEntry::query()->create([
            'user_id' => $userId,
            'generation_id' => $generationId,
            'type' => $type,
            'amount_nano_usd' => $amount->value,
            'description' => $description,
            'created_at' => now(),
        ]);
    }

    public function listForUser(int $userId, int $limit = 50): Collection
    {
        return LedgerEntry::query()
            ->where('user_id', $userId)
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    public function sumChargesForUser(int $userId): NanoUsd
    {
        $sum = LedgerEntry::query()
            ->where('user_id', $userId)
            ->where('type', LedgerEntryType::GenerationCharge)
            ->sum('amount_nano_usd');

        return NanoUsd::fromNano((int) $sum);
    }
}
