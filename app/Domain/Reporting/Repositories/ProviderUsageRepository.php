<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Repositories;

use App\Domain\Pixelforge\Data\UsageDay;
use App\Domain\Reporting\Models\ProviderUsageRecord;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

interface ProviderUsageRepository
{
    public function upsert(UsageDay $day): void;

    /**
     * @return Collection<int, ProviderUsageRecord>
     */
    public function between(CarbonInterface $from, CarbonInterface $to): Collection;

    public function lastSyncedAt(): ?CarbonInterface;
}
