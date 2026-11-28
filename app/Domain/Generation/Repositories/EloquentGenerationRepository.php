<?php

declare(strict_types=1);

namespace App\Domain\Generation\Repositories;

use App\Domain\Billing\ValueObjects\NanoUsd;
use App\Domain\Generation\Data\GenerationInput;
use App\Domain\Generation\Enums\GenerationStatus;
use App\Domain\Generation\Models\Generation;
use App\Domain\Pixelforge\Support\KeyFingerprint;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final class EloquentGenerationRepository implements GenerationRepository
{
    public function create(
        int $userId,
        GenerationInput $input,
        NanoUsd $estimatedProviderCost,
        NanoUsd $estimatedUserCost,
    ): Generation {
        return Generation::query()->create([
            'reference' => (string) Str::ulid(),
            'user_id' => $userId,
            'prompt' => $input->prompt,
            'size' => $input->size,
            'quality' => $input->quality,
            'reference_image_urls' => $input->referenceImageUrls,
            'status' => GenerationStatus::Queued,
            'submit_attempts' => 0,
            'provider_key_fingerprint' => KeyFingerprint::current(),
            'estimated_provider_cost_nano_usd' => $estimatedProviderCost->value,
            'estimated_user_cost_nano_usd' => $estimatedUserCost->value,
        ]);
    }

    public function find(int $id): ?Generation
    {
        return Generation::query()->find($id);
    }

    public function findForUser(int $userId, int $id): ?Generation
    {
        return Generation::query()->where('user_id', $userId)->whereKey($id)->first();
    }

    public function findByReference(string $reference): ?Generation
    {
        return Generation::query()->where('reference', $reference)->first();
    }

    public function findByProviderId(string $providerGenerationId): ?Generation
    {
        return Generation::query()->where('provider_generation_id', $providerGenerationId)->first();
    }

    public function lockById(int $id): ?Generation
    {
        return Generation::query()->whereKey($id)->lockForUpdate()->first();
    }

    public function lockByReference(string $reference): ?Generation
    {
        return Generation::query()->where('reference', $reference)->lockForUpdate()->first();
    }

    public function lockByProviderId(string $providerGenerationId): ?Generation
    {
        return Generation::query()
            ->where('provider_generation_id', $providerGenerationId)
            ->lockForUpdate()
            ->first();
    }

    public function save(Generation $generation): void
    {
        $generation->save();
    }

    public function paginateForUser(int $userId, int $perPage): LengthAwarePaginator
    {
        return Generation::query()
            ->where('user_id', $userId)
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    public function hasActiveForUser(int $userId): bool
    {
        return Generation::query()
            ->where('user_id', $userId)
            ->whereIn('status', [GenerationStatus::Queued, GenerationStatus::Processing])
            ->exists();
    }

    public function activeProviderCount(): int
    {
        return Generation::query()
            ->whereNotNull('provider_generation_id')
            ->whereIn('status', [GenerationStatus::Queued, GenerationStatus::Processing])
            ->count();
    }

    public function activeWithProviderIdOlderThan(CarbonInterface $before, int $limit = 50): Collection
    {
        return Generation::query()
            ->whereIn('status', [GenerationStatus::Queued, GenerationStatus::Processing])
            ->whereNotNull('provider_generation_id')
            ->where('submitted_at', '<=', $before)
            ->orderBy('submitted_at')
            ->limit($limit)
            ->get();
    }

    public function queuedWithoutProviderIdOlderThan(CarbonInterface $before, int $limit = 50): Collection
    {
        return Generation::query()
            ->where('status', GenerationStatus::Queued)
            ->whereNull('provider_generation_id')
            ->where('created_at', '<=', $before)
            ->orderBy('created_at')
            ->limit($limit)
            ->get();
    }

    public function activeOlderThan(CarbonInterface $before, int $limit = 100): Collection
    {
        return Generation::query()
            ->whereIn('status', [GenerationStatus::Queued, GenerationStatus::Processing])
            ->where('created_at', '<=', $before)
            ->orderBy('created_at')
            ->limit($limit)
            ->get();
    }

    public function incrementSubmitAttempts(int $id): int
    {
        Generation::query()->whereKey($id)->increment('submit_attempts');

        return (int) Generation::query()->whereKey($id)->value('submit_attempts');
    }
}
