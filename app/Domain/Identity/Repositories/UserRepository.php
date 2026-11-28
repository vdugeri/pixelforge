<?php

declare(strict_types=1);

namespace App\Domain\Identity\Repositories;

use App\Domain\Identity\Models\User;

interface UserRepository
{
    public function findByEmail(string $email): ?User;

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): User;

    /**
     * Locks the user row inside the caller's transaction.
     */
    public function lockById(int $id): ?User;

    public function save(User $user): void;
}
