<?php

declare(strict_types=1);

namespace App\Support\Logging;

use App\Support\Logging\Listeners\LogQueueEvents;
use App\Support\Logging\Listeners\LogScheduledTasks;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

final class LoggingServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Event::listen(JobProcessing::class, [LogQueueEvents::class, 'processing']);
        Event::listen(JobProcessed::class, [LogQueueEvents::class, 'processed']);
        Event::listen(JobFailed::class, [LogQueueEvents::class, 'failed']);

        Event::listen(ScheduledTaskFinished::class, [LogScheduledTasks::class, 'finished']);
        Event::listen(ScheduledTaskFailed::class, [LogScheduledTasks::class, 'failed']);
    }
}
