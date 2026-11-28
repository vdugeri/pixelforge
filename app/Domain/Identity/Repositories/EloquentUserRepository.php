<?php

declare(strict_types=1);

namespace App\Domain\Identity\Repositories;

use App\Domain\Identity\Models\User;

final class EloquentUserRepository implements UserRepository
{
    public function findByEmail(string $email): ?User
    {
        return User::query()->where('email', $email)->first();
    }

    public function create(array $attributes): User
    {
        return User::query()->create($attributes);
    }

    public function lockById(int $id): ?User
    {
        return User::query()->whereKey($id)->lockForUpdate()->first();
    }

    public function save(User $user): void
    {
        $user->save();
    }
}
