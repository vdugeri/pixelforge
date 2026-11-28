<?php

declare(strict_types=1);

namespace App\Domain\Billing\Repositories;

use App\Domain\Billing\Models\CreditHold;
use App\Domain\Billing\ValueObjects\NanoUsd;

interface CreditHoldRepository
{
    public function create(int $userId, int $generationId, NanoUsd $amount): CreditHold;

    public function activeForGeneration(int $generationId): ?CreditHold;

    public function activeSumForUser(int $userId): NanoUsd;

    public function save(CreditHold $hold): void;
}
