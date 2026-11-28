<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Services;

use App\Domain\Pixelforge\Support\KeyFingerprint;
use App\Domain\Reporting\Repositories\ProviderUsageRepository;
use App\Domain\Reporting\Repositories\ReportRepository;

/**
 * Detects the failure modes that leave webhooks silently dead: the API key in
 * use has no (or the wrong) webhook URL configured, or the public host changed
 * after the URL was registered. Generations still settle via polling, so the
 * app looks healthy while events never arrive.
 */
final class IntegrationHealthService
{
    private const GRACE_MINUTES = 10;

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
        $latestGeneration = $this->reports->latestProviderGenerationAt($since, $fingerprint);
        $lastEvent = $this->reports->lastProviderEventAt();

        // Stale means: a generation was accepted long enough ago that an event
        // should have arrived, yet no event came at or after it. The grace
        // period avoids alerting while a generation is still in flight.
        $stale = $latestGeneration !== null
            && $latestGeneration->lessThan(now()->subMinutes(self::GRACE_MINUTES))
            && ($lastEvent === null || $lastEvent->lessThan($latestGeneration));

        return [
            'key_fingerprint' => $fingerprint,
            'webhook_secret_fingerprint' => KeyFingerprint::of(config('pixelforge.webhook_secret')),
            'expected_webhook_url' => self::expectedWebhookUrl(),
            'events_last_24h' => $events,
            'last_event_received_at' => $lastEvent?->toIso8601String(),
            'latest_generation_at' => $latestGeneration?->toIso8601String(),
            'generations_last_24h' => $coverage['generations'],
            'generations_with_events_last_24h' => $coverage['with_events'],
            'webhook_stale' => $stale,
            'webhook_healthy' => $coverage['generations'] === 0 || ! $stale,
            'last_usage_sync_at' => $this->usage->lastSyncedAt()?->toIso8601String(),
            'checked_at' => now()->toIso8601String(),
        ];
    }

    private static function expectedWebhookUrl(): ?string
    {
        $appUrl = trim((string) config('app.url'));

        // Commands run outside the start script (e.g. `railway ssh`) do not
        // inherit the APP_URL it exports, so fall back to the platform domain.
        if ($appUrl === '' || $appUrl === 'http://localhost') {
            $platformDomain = env('RAILWAY_PUBLIC_DOMAIN');

            if (is_string($platformDomain) && $platformDomain !== '') {
                $appUrl = 'https://'.$platformDomain;
            }
        }

        if ($appUrl === '') {
            return null;
        }

        if (! str_contains($appUrl, '://')) {
            $appUrl = 'https://'.$appUrl;
        }

        return rtrim($appUrl, '/').'/webhooks/pixelforge';
    }
}
