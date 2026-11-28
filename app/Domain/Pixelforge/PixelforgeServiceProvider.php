<?php

declare(strict_types=1);

namespace App\Domain\Pixelforge;

use App\Domain\Pixelforge\Circuit\CircuitBreakerService;
use App\Domain\Pixelforge\Client\HttpPixelforgeClient;
use App\Domain\Pixelforge\Client\PixelforgeClient;
use App\Domain\Pixelforge\Client\ProviderRateLimiter;
use App\Domain\Pixelforge\Commands\CircuitCommand;
use App\Domain\Pixelforge\Commands\OpsSnapshotCommand;
use App\Domain\Pixelforge\Pricing\HttpPricingClient;
use App\Domain\Pixelforge\Pricing\PricingClient;
use App\Domain\Pixelforge\Pricing\PricingService;
use App\Domain\Pixelforge\Repositories\CircuitBreakerRepository;
use App\Domain\Pixelforge\Repositories\EloquentCircuitBreakerRepository;
use App\Domain\Pixelforge\Repositories\EloquentProviderEventRepository;
use App\Domain\Pixelforge\Repositories\ProviderEventRepository;
use App\Domain\Pixelforge\Services\ProviderEventProcessor;
use App\Domain\Pixelforge\Support\SignatureVerifier;
use App\Domain\Pixelforge\Webhooks\PixelforgeWebhookService;
use Illuminate\Support\ServiceProvider;

final class PixelforgeServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PixelforgeClient::class, HttpPixelforgeClient::class);
        $this->app->bind(PricingClient::class, HttpPricingClient::class);
        $this->app->bind(ProviderEventRepository::class, EloquentProviderEventRepository::class);
        $this->app->bind(CircuitBreakerRepository::class, EloquentCircuitBreakerRepository::class);

        $this->app->singleton(ProviderRateLimiter::class, fn (): ProviderRateLimiter => ProviderRateLimiter::fromConfig());
        $this->app->singleton(CircuitBreakerService::class);
        $this->app->singleton(PricingService::class);
        $this->app->singleton(SignatureVerifier::class);

        $this->app->scoped(ProviderEventProcessor::class);
        $this->app->scoped(PixelforgeWebhookService::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                CircuitCommand::class,
                OpsSnapshotCommand::class,
            ]);
        }
    }
}
