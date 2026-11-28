<?php

declare(strict_types=1);

namespace App\Domain\Generation\Repositories;

use App\Domain\Billing\ValueObjects\NanoUsd;
use App\Domain\Generation\Data\GenerationInput;
use App\Domain\Generation\Models\Generation;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface GenerationRepository
{
    public function create(
        int $userId,
        GenerationInput $input,
        NanoUsd $estimatedProviderCost,
        NanoUsd $estimatedUserCost,
    ): Generation;

    public function find(int $id): ?Generation;

    public function findForUser(int $userId, int $id): ?Generation;

    public function findByReference(string $reference): ?Generation;

    public function findByProviderId(string $providerGenerationId): ?Generation;

    public function lockById(int $id): ?Generation;

    public function lockByReference(string $reference): ?Generation;

    public function lockByProviderId(string $providerGenerationId): ?Generation;

    public function save(Generation $generation): void;

    public function paginateForUser(int $userId, int $perPage): LengthAwarePaginator;

    public function hasActiveForUser(int $userId): bool;

    public function activeProviderCount(): int;

    /**
     * @return Collection<int, Generation>
     */
    public function activeWithProviderIdOlderThan(CarbonInterface $before, int $limit = 50): Collection;

    /**
     * @return Collection<int, Generation>
     */
    public function queuedWithoutProviderIdOlderThan(CarbonInterface $before, int $limit = 50): Collection;

    /**
     * @return Collection<int, Generation>
     */
    public function activeOlderThan(CarbonInterface $before, int $limit = 100): Collection;

    public function incrementSubmitAttempts(int $id): int;
}
