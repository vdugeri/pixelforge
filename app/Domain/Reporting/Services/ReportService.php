<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Services;

use App\Domain\Reporting\Models\ProviderUsageRecord;
use App\Domain\Reporting\Repositories\ProviderUsageRepository;
use App\Domain\Reporting\Repositories\ReportRepository;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

final class ReportService
{
    public function __construct(
        private readonly ReportRepository $reports,
        private readonly ProviderUsageRepository $usage,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(CarbonInterface $from, CarbonInterface $to): array
    {
        $from = CarbonImmutable::instance($from)->utc()->startOfDay();
        $to = CarbonImmutable::instance($to)->utc()->startOfDay();

        $revenueByDay = $this->reports->revenueByDay($from, $to);
        $localByDay = $this->reports->localCostByDay($from, $to);
        $usageByDay = $this->usage->between($from, $to)
            ->keyBy(static fn (ProviderUsageRecord $record): string => $record->usage_date->toDateString());

        $days = [];
        $totals = [
            'revenue_nano_usd' => 0,
            'provider_cost_usage_nano_usd' => 0,
            'provider_cost_local_nano_usd' => 0,
            'profit_nano_usd' => 0,
            'generations_usage' => 0,
            'generations_local' => 0,
        ];

        $tokenTotals = [
            'usage' => $this->zeroTokens(),
            'local' => $this->zeroTokens(),
        ];

        for ($date = $from; $date->lessThanOrEqualTo($to); $date = $date->addDay()) {
            $key = $date->toDateString();
            $revenue = $revenueByDay[$key] ?? 0;
            $local = $localByDay[$key] ?? $this->zeroLocal();
            $usage = $usageByDay->get($key);
            $usageCost = $usage?->provider_cost_nano_usd ?? 0;

            $usageTokens = [
                'input_text_tokens' => $usage?->input_text_tokens ?? 0,
                'input_image_tokens' => $usage?->input_image_tokens ?? 0,
                'output_tokens' => $usage?->output_tokens ?? 0,
                'reasoning_tokens' => $usage?->reasoning_tokens ?? 0,
                'total_tokens' => $usage === null ? 0 : (
                    $usage->input_text_tokens
                    + $usage->input_image_tokens
                    + $usage->output_tokens
                    + $usage->reasoning_tokens
                ),
            ];

            $localTokens = [
                'input_text_tokens' => $local['input_text_tokens'],
                'input_image_tokens' => $local['input_image_tokens'],
                'output_tokens' => $local['output_tokens'],
                'reasoning_tokens' => $local['reasoning_tokens'],
                'total_tokens' => $local['total_tokens'],
            ];

            $days[] = [
                'date' => $key,
                'is_current_day' => $date->isToday(),
                'has_usage' => $usage !== null,
                'revenue_nano_usd' => $revenue,
                'provider_cost_usage_nano_usd' => $usageCost,
                'provider_cost_local_nano_usd' => $local['provider_cost'],
                'profit_nano_usd' => $revenue - $usageCost,
                'provider_cost_delta_nano_usd' => $local['provider_cost'] - $usageCost,
                'generations_usage' => $usage?->generations ?? 0,
                'generations_local' => $local['generations'],
                'tokens_usage' => $usageTokens,
                'tokens_local' => $localTokens,
            ];

            $totals['revenue_nano_usd'] += $revenue;
            $totals['provider_cost_usage_nano_usd'] += $usageCost;
            $totals['provider_cost_local_nano_usd'] += $local['provider_cost'];
            $totals['profit_nano_usd'] += $revenue - $usageCost;
            $totals['generations_usage'] += $usage?->generations ?? 0;
            $totals['generations_local'] += $local['generations'];

            foreach ($tokenTotals['usage'] as $tokenKey => $value) {
                $tokenTotals['usage'][$tokenKey] = $value + $usageTokens[$tokenKey];
            }

            foreach ($tokenTotals['local'] as $tokenKey => $value) {
                $tokenTotals['local'][$tokenKey] = $value + $localTokens[$tokenKey];
            }
        }

        return [
            'range' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
            ],
            'days' => $days,
            'per_user' => $this->perUser($from, $to),
            'totals' => [
                ...$totals,
                'provider_cost_delta_nano_usd' => $totals['provider_cost_local_nano_usd'] - $totals['provider_cost_usage_nano_usd'],
                'margin_percent' => $totals['revenue_nano_usd'] === 0
                    ? null
                    : round(($totals['profit_nano_usd'] / $totals['revenue_nano_usd']) * 100, 2),
            ],
            'tokens' => $tokenTotals,
            'reconciliation' => [
                'provider_cost_delta_nano_usd' => $totals['provider_cost_local_nano_usd'] - $totals['provider_cost_usage_nano_usd'],
                'tokens_match' => $tokenTotals['usage'] === $tokenTotals['local'],
                'missing_usage_days' => collect($days)
                    ->where('has_usage', false)
                    ->where('is_current_day', false)
                    ->where('generations_local', '>', 0)
                    ->pluck('date')
                    ->values()
                    ->all(),
            ],
            'last_synced_at' => $this->usage->lastSyncedAt()?->toIso8601String(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function perUser(CarbonInterface $from, CarbonInterface $to): array
    {
        $revenue = $this->reports->revenueByUser($from, $to);
        $local = $this->reports->localCostByUser($from, $to);

        $userIds = array_values(array_unique([
            ...array_keys($revenue),
            ...array_keys($local),
        ]));

        $users = $this->reports->usersByIds($userIds);

        $rows = [];

        foreach ($userIds as $userId) {
            $charged = $revenue[$userId] ?? 0;
            $providerCost = $local[$userId]['provider_cost'] ?? 0;

            $rows[] = [
                'user_id' => $userId,
                'name' => $users[$userId]['name'] ?? "User #{$userId}",
                'email' => $users[$userId]['email'] ?? null,
                'revenue_nano_usd' => $charged,
                'provider_cost_nano_usd' => $providerCost,
                'profit_nano_usd' => $charged - $providerCost,
                'generations' => $local[$userId]['generations'] ?? 0,
            ];
        }

        usort($rows, static fn (array $a, array $b): int => $b['revenue_nano_usd'] <=> $a['revenue_nano_usd']);

        return $rows;
    }

    /**
     * @return array<string, int>
     */
    private function zeroTokens(): array
    {
        return [
            'input_text_tokens' => 0,
            'input_image_tokens' => 0,
            'output_tokens' => 0,
            'reasoning_tokens' => 0,
            'total_tokens' => 0,
        ];
    }

    /**
     * @return array<string, int>
     */
    private function zeroLocal(): array
    {
        return [
            'provider_cost' => 0,
            'generations' => 0,
            ...$this->zeroTokens(),
        ];
    }
}
