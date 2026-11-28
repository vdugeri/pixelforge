<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Services;

use App\Domain\Billing\ValueObjects\NanoUsd;
use App\Domain\Pixelforge\Client\PixelforgeClient;
use App\Domain\Reporting\Repositories\ProviderUsageRepository;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;

final class ProviderUsageSyncService
{
    public function __construct(
        private readonly PixelforgeClient $client,
        private readonly ProviderUsageRepository $records,
    ) {}

    /**
     * Fetches provider usage in chunks of at most 92 days (the API maximum).
     */
    public function sync(CarbonInterface $start, CarbonInterface $end): int
    {
        $cursor = CarbonImmutable::instance($start)->utc()->startOfDay();
        $end = CarbonImmutable::instance($end)->utc()->startOfDay();
        $daysStored = 0;
        $totalCost = NanoUsd::zero();

        while ($cursor->lessThanOrEqualTo($end)) {
            $chunkEnd = $cursor->addDays(91);
            $chunkEnd = $chunkEnd->greaterThan($end) ? $end : $chunkEnd;

            $report = $this->client->usage($cursor, $chunkEnd);

            foreach ($report->days as $day) {
                $this->records->upsert($day);
                $totalCost = $totalCost->add($day->costNanoUsd);
                $daysStored++;
            }

            $cursor = $chunkEnd->addDay();
        }

        Log::info('usage.synced', [
            'event' => 'usage.synced',
            'start_date' => CarbonImmutable::instance($start)->toDateString(),
            'end_date' => CarbonImmutable::instance($end)->toDateString(),
            'days' => $daysStored,
            'provider_cost_nano_usd' => $totalCost->value,
        ]);

        return $daysStored;
    }
}
