<?php

declare(strict_types=1);

namespace App\Domain\Pixelforge\Commands;

use App\Domain\Generation\Repositories\GenerationRepository;
use App\Domain\Pixelforge\Repositories\ProviderEventRepository;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class OpsSnapshotCommand extends Command
{
    protected $signature = 'ops:snapshot';

    protected $description = 'Log an operational snapshot (counts only, no customer content).';

    public function handle(
        GenerationRepository $generations,
        ProviderEventRepository $events,
    ): int {
        $snapshot = [
            'event' => 'ops.snapshot',
            'active_provider_generations' => $generations->activeProviderCount(),
            'pending_events' => $events->pendingCount(),
            'failed_jobs' => $this->failedJobsCount(),
            'queued_jobs' => $this->queuedJobsCount(),
        ];

        Log::info('ops.snapshot', $snapshot);
        $this->line(json_encode($snapshot, JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }

    private function failedJobsCount(): int
    {
        return DB::table('failed_jobs')->count();
    }

    private function queuedJobsCount(): int
    {
        return DB::table('jobs')->count();
    }
}
