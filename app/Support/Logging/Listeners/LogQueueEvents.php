<?php

declare(strict_types=1);

namespace App\Support\Logging\Listeners;

use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;

final class LogQueueEvents
{
    public function processing(JobProcessing $event): void
    {
        $context = [
            'job_id' => $event->job->uuid() ?? (string) $event->job->getJobId(),
            'queue' => $event->job->getQueue(),
            'attempt' => $event->job->attempts(),
            'job_class' => $this->jobClass($event->job->payload()),
        ];

        Context::add($context);
        Context::add('job_started_at', microtime(true));

        Log::info('job.processing', [
            'event' => 'job.processing',
            ...$context,
        ]);
    }

    public function processed(JobProcessed $event): void
    {
        Log::info('job.processed', [
            'event' => 'job.processed',
            'duration_ms' => $this->duration(),
        ]);
    }

    public function failed(JobFailed $event): void
    {
        Log::error('job.failed', [
            'event' => 'job.failed',
            'duration_ms' => $this->duration(),
            'exception_class' => $event->exception::class,
            'error_message' => $event->exception->getMessage(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function jobClass(array $payload): string
    {
        return (string) ($payload['displayName'] ?? $payload['job'] ?? 'unknown');
    }

    private function duration(): ?int
    {
        $startedAt = Context::get('job_started_at');

        return is_numeric($startedAt)
            ? (int) round((microtime(true) - (float) $startedAt) * 1000)
            : null;
    }
}
