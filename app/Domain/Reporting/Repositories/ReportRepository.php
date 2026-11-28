<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Repositories;

use Carbon\CarbonInterface;

interface ReportRepository
{
    /**
     * @return array<string, int> date => charged nano-USD (positive)
     */
    public function revenueByDay(CarbonInterface $from, CarbonInterface $to): array;

    /**
     * @return array<string, array<string, int>>
     */
    public function localCostByDay(CarbonInterface $from, CarbonInterface $to, ?string $fingerprint = null): array;

    /**
     * @return array<int, int> user id => charged nano-USD (positive)
     */
    public function revenueByUser(CarbonInterface $from, CarbonInterface $to): array;

    /**
     * @return array<int, array<string, int>> user id => local provider cost and tokens
     */
    public function localCostByUser(CarbonInterface $from, CarbonInterface $to): array;

    /**
     * @param  list<int>  $userIds
     * @return array<int, array{name: string, email: string}>
     */
    public function usersByIds(array $userIds): array;

    public function lastProviderEventAt(): ?CarbonInterface;

    public function providerEventCountSince(CarbonInterface $since): int;

    public function latestProviderGenerationAt(CarbonInterface $since, ?string $fingerprint): ?CarbonInterface;

    /**
     * @return array{generations: int, with_events: int}
     */
    public function webhookCoverage(CarbonInterface $since, ?string $fingerprint): array;
}
