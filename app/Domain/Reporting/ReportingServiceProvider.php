<?php

declare(strict_types=1);

namespace App\Domain\Reporting;

use App\Domain\Reporting\Commands\IntegrationDoctorCommand;
use App\Domain\Reporting\Controllers\AdminReportController;
use App\Domain\Reporting\Repositories\EloquentProviderUsageRepository;
use App\Domain\Reporting\Repositories\EloquentReportRepository;
use App\Domain\Reporting\Repositories\ProviderUsageRepository;
use App\Domain\Reporting\Repositories\ReportRepository;
use App\Domain\Reporting\Services\IntegrationHealthService;
use App\Domain\Reporting\Services\ProviderUsageSyncService;
use App\Domain\Reporting\Services\ReportService;
use Illuminate\Support\ServiceProvider;

final class ReportingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ReportRepository::class, EloquentReportRepository::class);
        $this->app->bind(ProviderUsageRepository::class, EloquentProviderUsageRepository::class);
        $this->app->scoped(ReportService::class);
        $this->app->scoped(ProviderUsageSyncService::class);
        $this->app->scoped(IntegrationHealthService::class);
        $this->app->scoped(AdminReportController::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                IntegrationDoctorCommand::class,
            ]);
        }
    }
}
