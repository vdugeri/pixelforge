<?php

declare(strict_types=1);

namespace App\Domain\Pixelforge\Repositories;

use App\Domain\Pixelforge\Models\ProviderEvent;
use Illuminate\Support\Collection;

final class EloquentProviderEventRepository implements ProviderEventRepository
{
    public function createIfAbsent(array $attributes): array
    {
        $event = ProviderEvent::query()->firstOrCreate(
            ['provider_event_id' => $attributes['provider_event_id']],
            $attributes,
        );

        return [$event, $event->wasRecentlyCreated];
    }

    public function find(int $id): ?ProviderEvent
    {
        return ProviderEvent::query()->find($id);
    }

    public function pending(int $limit = 50): Collection
    {
        return ProviderEvent::query()
            ->whereNull('processed_at')
            ->where('attempts', '<', 10)
            ->orderBy('received_at')
            ->limit($limit)
            ->get();
    }

    public function pendingCount(): int
    {
        return ProviderEvent::query()->whereNull('processed_at')->count();
    }

    public function markProcessed(ProviderEvent $event): void
    {
        $event->processed_at = now();
        $event->last_error = null;
        $event->save();
    }

    public function recordFailure(ProviderEvent $event, string $error): void
    {
        $event->attempts = $event->attempts + 1;
        $event->last_error = mb_substr($error, 0, 1000);
        $event->save();
    }
}
