<?php

declare(strict_types=1);

namespace App\Domain\Billing;

use App\Domain\Billing\Repositories\CreditHoldRepository;
use App\Domain\Billing\Repositories\EloquentCreditHoldRepository;
use App\Domain\Billing\Repositories\EloquentLedgerRepository;
use App\Domain\Billing\Repositories\LedgerRepository;
use App\Domain\Billing\Services\BillingService;
use Illuminate\Support\ServiceProvider;

final class BillingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(LedgerRepository::class, EloquentLedgerRepository::class);
        $this->app->bind(CreditHoldRepository::class, EloquentCreditHoldRepository::class);
        $this->app->scoped(BillingService::class);
    }
}
