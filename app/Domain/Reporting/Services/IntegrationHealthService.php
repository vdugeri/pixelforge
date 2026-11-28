<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Services;

use App\Domain\Pixelforge\Support\KeyFingerprint;
use App\Domain\Reporting\Repositories\ProviderUsageRepository;
use App\Domain\Reporting\Repositories\ReportRepository;

/**
 * Detects the failure mode where the API key in use has no (or the wrong)
 * webhook URL configured: events never arrive, yet generations still settle via
 * polling, so the app looks healthy while webhooks are silently dead.
 */
final class IntegrationHealthService
{
    public function __construct(
        private readonly ReportRepository $reports,
        private readonly ProviderUsageRepository $usage,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        $since = now()->subDay();
        $fingerprint = KeyFingerprint::current();
        $coverage = $this->reports->webhookCoverage($since, $fingerprint);
        $events = $this->reports->providerEventCountSince($since);

        // With no generations to observe, there is nothing to prove unhealthy.
        $healthy = $coverage['generations'] === 0 || $coverage['with_events'] > 0;

        return [
            'key_fingerprint' => $fingerprint,
            'webhook_secret_fingerprint' => KeyFingerprint::of(config('pixelforge.webhook_secret')),
            'events_last_24h' => $events,
            'last_event_received_at' => $this->reports->lastProviderEventAt()?->toIso8601String(),
            'generations_last_24h' => $coverage['generations'],
            'generations_with_events_last_24h' => $coverage['with_events'],
            'webhook_healthy' => $healthy,
            'last_usage_sync_at' => $this->usage->lastSyncedAt()?->toIso8601String(),
            'checked_at' => now()->toIso8601String(),
        ];
    }
}
