<?php

declare(strict_types=1);

namespace App\Domain\Generation\Jobs;

use App\Domain\Generation\Repositories\GenerationRepository;
use App\Domain\Generation\Services\GenerationService;
use App\Domain\Pixelforge\Jobs\ProcessProviderEventJob;
use App\Domain\Pixelforge\Repositories\ProviderEventRepository;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Scheduler heartbeat: expires stale work, re-dispatches polls, retries
 * unsubmitted rows, and re-queues unprocessed provider events.
 */
final class PollPendingGenerationsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct()
    {
        $this->onQueue((string) config('pixelforge.queues.default', 'default'));
    }

    public function handle(
        GenerationRepository $generations,
        GenerationService $service,
        ProviderEventRepository $events,
    ): void {
        $expired = $service->expireStale(
            now()->subMinutes((int) config('generation.terminal_timeout_minutes', 15)),
        );

        $polled = 0;

        foreach ($generations->activeWithProviderIdOlderThan(
            now()->subSeconds((int) config('generation.poll_after_seconds', 45)),
        ) as $generation) {
            PollGenerationJob::dispatch($generation->getKey());
            $polled++;
        }

        $resubmitted = 0;

        foreach ($generations->queuedWithoutProviderIdOlderThan(now()->subMinutes(5)) as $generation) {
            SubmitGenerationJob::dispatch($generation->getKey());
            $resubmitted++;
        }

        $reprocessed = 0;

        foreach ($events->pending(50) as $event) {
            ProcessProviderEventJob::dispatch($event->getKey());
            $reprocessed++;
        }

        Log::info('ops.snapshot', [
            'event' => 'ops.snapshot',
            'active_generations' => $generations->activeProviderCount(),
            'pending_events' => $events->pendingCount(),
            'polled' => $polled,
            'resubmitted' => $resubmitted,
            'reprocessed_events' => $reprocessed,
            'expired' => $expired,
        ]);
    }
}
