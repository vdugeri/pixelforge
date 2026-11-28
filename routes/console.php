<?php

use App\Domain\Generation\Jobs\PollPendingGenerationsJob;
use App\Domain\Reporting\Jobs\SyncProviderUsageJob;
use Illuminate\Support\Facades\Schedule;

Schedule::job(new PollPendingGenerationsJob)
    ->everyMinute()
    ->withoutOverlapping();

Schedule::job(new SyncProviderUsageJob)
    ->hourly()
    ->withoutOverlapping();

Schedule::command('ops:snapshot')
    ->everyFiveMinutes()
    ->withoutOverlapping();
