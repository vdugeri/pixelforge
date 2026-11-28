<?php

declare(strict_types=1);

namespace App\Support\Logging\Listeners;

use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Support\Facades\Log;

final class LogScheduledTasks
{
    public function finished(ScheduledTaskFinished $event): void
    {
        Log::info('scheduler.task_finished', [
            'event' => 'scheduler.task_finished',
            'task' => $event->task->getSummaryForDisplay(),
            'duration_ms' => (int) round($event->runtime * 1000),
        ]);
    }

    public function failed(ScheduledTaskFailed $event): void
    {
        Log::error('scheduler.task_failed', [
            'event' => 'scheduler.task_failed',
            'task' => $event->task->getSummaryForDisplay(),
            'exception_class' => $event->exception::class,
            'error_message' => $event->exception->getMessage(),
        ]);
    }
}
