<?php

declare(strict_types=1);

namespace App\Domain\Generation;

use App\Domain\Generation\Repositories\EloquentGenerationRepository;
use App\Domain\Generation\Repositories\GenerationRepository;
use App\Domain\Generation\Services\GenerationService;
use Illuminate\Support\ServiceProvider;

final class GenerationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(GenerationRepository::class, EloquentGenerationRepository::class);
        $this->app->scoped(GenerationService::class);
    }
}
