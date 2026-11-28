<?php

declare(strict_types=1);

namespace App\Domain\Pixelforge\Repositories;

use App\Domain\Pixelforge\Models\ProviderEvent;
use Illuminate\Support\Collection;

interface ProviderEventRepository
{
    /**
     * @param  array<string, mixed>  $attributes
     * @return array{0: ProviderEvent, 1: bool} The event and whether it was just created.
     */
    public function createIfAbsent(array $attributes): array;

    public function find(int $id): ?ProviderEvent;

    /**
     * @return Collection<int, ProviderEvent>
     */
    public function pending(int $limit = 50): Collection;

    public function pendingCount(): int;

    public function markProcessed(ProviderEvent $event): void;

    public function recordFailure(ProviderEvent $event, string $error): void;
}
