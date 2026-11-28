<?php

use App\Domain\Billing\BillingServiceProvider;
use App\Domain\Generation\GenerationServiceProvider;
use App\Domain\Identity\IdentityServiceProvider;
use App\Domain\Pixelforge\PixelforgeServiceProvider;
use App\Domain\Reporting\ReportingServiceProvider;
use App\Providers\AppServiceProvider;
use App\Support\Logging\LoggingServiceProvider;

return [
    AppServiceProvider::class,
    LoggingServiceProvider::class,
    IdentityServiceProvider::class,
    GenerationServiceProvider::class,
    BillingServiceProvider::class,
    PixelforgeServiceProvider::class,
    ReportingServiceProvider::class,
];
