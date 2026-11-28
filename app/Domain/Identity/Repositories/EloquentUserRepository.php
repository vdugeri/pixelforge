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

    /**
     * Serialises balance changes for a user.
     *
     * This must be FOR NO KEY UPDATE, not FOR UPDATE: inserting a generation or
     * credit hold takes a FOR KEY SHARE lock on the user row through its
     * foreign key, and FOR UPDATE conflicts with that. Two concurrent requests
     * would each hold a key-share lock while waiting for the other's, which
     * Postgres resolves by aborting one with a deadlock. We never change the
     * user's key, so the weaker lock is sufficient.
     */
    public function lockById(int $id): ?User
    {
        return User::query()->whereKey($id)->lock('for no key update')->first();
    }

    public function save(User $user): void
    {
        $user->save();
    }
}
