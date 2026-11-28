<?php

declare(strict_types=1);

namespace App\Domain\Billing\Repositories;

use App\Domain\Billing\Enums\LedgerEntryType;
use App\Domain\Billing\Models\LedgerEntry;
use App\Domain\Billing\ValueObjects\NanoUsd;
use Illuminate\Support\Collection;

interface LedgerRepository
{
    /**
     * Inserts once per generation; a second call returns the existing entry.
     * Returns null when a different entry type already owns the generation.
     */
    public function createOnce(
        int $userId,
        ?int $generationId,
        LedgerEntryType $type,
        NanoUsd $amount,
        string $description,
    ): ?LedgerEntry;

    /**
     * @return Collection<int, LedgerEntry>
     */
    public function listForUser(int $userId, int $limit = 50): Collection;

    public function sumChargesForUser(int $userId): NanoUsd;
}
