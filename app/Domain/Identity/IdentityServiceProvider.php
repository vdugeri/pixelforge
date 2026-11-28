<?php

declare(strict_types=1);

namespace App\Domain\Identity;

use App\Domain\Identity\Repositories\EloquentUserRepository;
use App\Domain\Identity\Repositories\UserRepository;
use App\Domain\Identity\Services\AuthService;
use Illuminate\Support\ServiceProvider;

final class IdentityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(UserRepository::class, EloquentUserRepository::class);
        $this->app->scoped(AuthService::class);
    }
}
