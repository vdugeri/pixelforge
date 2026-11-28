<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Repositories;

use App\Domain\Pixelforge\Data\UsageDay;
use App\Domain\Reporting\Models\ProviderUsageRecord;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

final class EloquentProviderUsageRepository implements ProviderUsageRepository
{
    public function upsert(UsageDay $day): void
    {
        ProviderUsageRecord::query()->updateOrCreate(
            ['usage_date' => $day->date->toDateString()],
            [
                'generations' => $day->generations,
                'input_text_tokens' => $day->inputTextTokens,
                'input_image_tokens' => $day->inputImageTokens,
                'output_tokens' => $day->outputTokens,
                'reasoning_tokens' => $day->reasoningTokens,
                'provider_cost_usd' => $day->costUsd,
                'provider_cost_nano_usd' => $day->costNanoUsd->value,
                'raw' => $day->toArray(),
                'synced_at' => now(),
            ],
        );
    }

    public function between(CarbonInterface $from, CarbonInterface $to): Collection
    {
        return ProviderUsageRecord::query()
            ->whereDate('usage_date', '>=', $from->toDateString())
            ->whereDate('usage_date', '<=', $to->toDateString())
            ->orderBy('usage_date')
            ->get();
    }

    public function lastSyncedAt(): ?CarbonInterface
    {
        $value = ProviderUsageRecord::query()->max('synced_at');

        return $value === null ? null : CarbonImmutable::parse($value);
    }
}
