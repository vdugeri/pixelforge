<?php

declare(strict_types=1);

namespace App\Domain\Pixelforge\Repositories;

use App\Domain\Pixelforge\Models\CircuitBreaker;
use Illuminate\Support\Collection;

final class EloquentCircuitBreakerRepository implements CircuitBreakerRepository
{
    public function findByName(string $name): ?CircuitBreaker
    {
        return CircuitBreaker::query()->whereKey($name)->first();
    }

    public function lockByName(string $name): ?CircuitBreaker
    {
        return CircuitBreaker::query()->whereKey($name)->lockForUpdate()->first();
    }

    public function firstOrCreate(string $name): CircuitBreaker
    {
        return CircuitBreaker::query()->firstOrCreate(
            ['name' => $name],
            [
                'state' => 'closed',
                'consecutive_failures' => 0,
                'cooldown_seconds' => (int) config('pixelforge.circuit_breaker.cooldown_seconds', 30),
            ],
        );
    }

    public function all(): Collection
    {
        return CircuitBreaker::query()->orderBy('name')->get();
    }

    public function save(CircuitBreaker $circuit): void
    {
        $circuit->save();
    }

    public function closeAll(): void
    {
        CircuitBreaker::query()->update([
            'state' => 'closed',
            'consecutive_failures' => 0,
            'opened_at' => null,
            'open_until' => null,
            'probe_started_at' => null,
            'cooldown_seconds' => (int) config('pixelforge.circuit_breaker.cooldown_seconds', 30),
            'updated_at' => now(),
        ]);
    }
}
