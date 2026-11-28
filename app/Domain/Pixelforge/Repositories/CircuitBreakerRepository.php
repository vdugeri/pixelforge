<?php

declare(strict_types=1);

namespace App\Domain\Pixelforge\Repositories;

use App\Domain\Pixelforge\Models\CircuitBreaker;
use Illuminate\Support\Collection;

interface CircuitBreakerRepository
{
    public function findByName(string $name): ?CircuitBreaker;

    public function lockByName(string $name): ?CircuitBreaker;

    public function firstOrCreate(string $name): CircuitBreaker;

    /**
     * @return Collection<int, CircuitBreaker>
     */
    public function all(): Collection;

    public function save(CircuitBreaker $circuit): void;

    public function closeAll(): void;
}
