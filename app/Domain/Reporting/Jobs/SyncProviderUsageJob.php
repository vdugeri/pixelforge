<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Jobs;

use App\Domain\Pixelforge\Exceptions\PixelforgeException;
use App\Domain\Reporting\Services\ProviderUsageSyncService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

final class SyncProviderUsageJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct()
    {
        $this->onQueue((string) config('pixelforge.queues.default', 'default'));
    }

    public function handle(ProviderUsageSyncService $sync): void
    {
        try {
            $sync->sync(now()->subDays(30)->startOfDay(), now());
        } catch (PixelforgeException $exception) {
            // Usage sync is best effort; the report surfaces the last sync time.
            Log::warning('usage.sync_skipped', [
                'event' => 'usage.sync_skipped',
                'error_code' => $exception->providerCode,
                'provider_http_status' => $exception->httpStatus,
            ]);
        }
    }
}
