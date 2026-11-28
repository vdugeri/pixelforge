<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Repositories;

use App\Domain\Billing\Enums\LedgerEntryType;
use App\Domain\Billing\Models\LedgerEntry;
use App\Domain\Generation\Enums\GenerationStatus;
use App\Domain\Generation\Models\Generation;
use App\Domain\Identity\Models\User;
use App\Domain\Pixelforge\Models\ProviderEvent;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

final class EloquentReportRepository implements ReportRepository
{
    public function revenueByDay(CarbonInterface $from, CarbonInterface $to): array
    {
        $rows = LedgerEntry::query()
            ->where('type', LedgerEntryType::GenerationCharge)
            ->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])
            ->selectRaw("to_char(created_at AT TIME ZONE 'UTC', 'YYYY-MM-DD') as day, SUM(amount_nano_usd) as total")
            ->groupByRaw("to_char(created_at AT TIME ZONE 'UTC', 'YYYY-MM-DD')")
            ->pluck('total', 'day');

        $result = [];

        foreach ($rows as $day => $total) {
            // Ledger charges are negative; revenue is the positive magnitude.
            $result[(string) $day] = -((int) $total);
        }

        return $result;
    }

    public function localCostByDay(CarbonInterface $from, CarbonInterface $to, ?string $fingerprint = null): array
    {
        $rows = Generation::query()
            ->where('status', GenerationStatus::Succeeded)
            ->whereBetween('completed_at', [$from->startOfDay(), $to->endOfDay()])
            ->when($fingerprint !== null, fn ($query) => $query->where('provider_key_fingerprint', $fingerprint))
            ->selectRaw(<<<'SQL'
                to_char(completed_at AT TIME ZONE 'UTC', 'YYYY-MM-DD') as day,
                COALESCE(SUM(actual_provider_cost_nano_usd), 0) as provider_cost,
                COUNT(*) as generations,
                COALESCE(SUM(input_text_tokens), 0) as input_text_tokens,
                COALESCE(SUM(input_image_tokens), 0) as input_image_tokens,
                COALESCE(SUM(output_tokens), 0) as output_tokens,
                COALESCE(SUM(reasoning_tokens), 0) as reasoning_tokens,
                COALESCE(SUM(total_tokens), 0) as total_tokens
                SQL)
            ->groupByRaw("to_char(completed_at AT TIME ZONE 'UTC', 'YYYY-MM-DD')")
            ->get();

        $result = [];

        foreach ($rows as $row) {
            $result[(string) $row->day] = [
                'provider_cost' => (int) $row->provider_cost,
                'generations' => (int) $row->generations,
                'input_text_tokens' => (int) $row->input_text_tokens,
                'input_image_tokens' => (int) $row->input_image_tokens,
                'output_tokens' => (int) $row->output_tokens,
                'reasoning_tokens' => (int) $row->reasoning_tokens,
                'total_tokens' => (int) $row->total_tokens,
            ];
        }

        return $result;
    }

    public function revenueByUser(CarbonInterface $from, CarbonInterface $to): array
    {
        $rows = LedgerEntry::query()
            ->where('type', LedgerEntryType::GenerationCharge)
            ->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])
            ->selectRaw('user_id, SUM(amount_nano_usd) as total')
            ->groupBy('user_id')
            ->pluck('total', 'user_id');

        $result = [];

        foreach ($rows as $userId => $total) {
            $result[(int) $userId] = -((int) $total);
        }

        return $result;
    }

    public function localCostByUser(CarbonInterface $from, CarbonInterface $to): array
    {
        $rows = Generation::query()
            ->where('status', GenerationStatus::Succeeded)
            ->whereBetween('completed_at', [$from->startOfDay(), $to->endOfDay()])
            ->selectRaw(<<<'SQL'
                user_id,
                COALESCE(SUM(actual_provider_cost_nano_usd), 0) as provider_cost,
                COUNT(*) as generations,
                COALESCE(SUM(input_text_tokens), 0) as input_text_tokens,
                COALESCE(SUM(input_image_tokens), 0) as input_image_tokens,
                COALESCE(SUM(output_tokens), 0) as output_tokens,
                COALESCE(SUM(reasoning_tokens), 0) as reasoning_tokens,
                COALESCE(SUM(total_tokens), 0) as total_tokens
                SQL)
            ->groupBy('user_id')
            ->get();

        $result = [];

        foreach ($rows as $row) {
            $result[(int) $row->user_id] = [
                'provider_cost' => (int) $row->provider_cost,
                'generations' => (int) $row->generations,
                'input_text_tokens' => (int) $row->input_text_tokens,
                'input_image_tokens' => (int) $row->input_image_tokens,
                'output_tokens' => (int) $row->output_tokens,
                'reasoning_tokens' => (int) $row->reasoning_tokens,
                'total_tokens' => (int) $row->total_tokens,
            ];
        }

        return $result;
    }

    public function usersByIds(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        return User::query()
            ->whereIn('id', $userIds)
            ->get(['id', 'name', 'email'])
            ->mapWithKeys(static fn (User $user): array => [
                $user->getKey() => ['name' => $user->name, 'email' => $user->email],
            ])
            ->all();
    }

    public function lastProviderEventAt(): ?CarbonInterface
    {
        $receivedAt = ProviderEvent::query()->max('received_at');

        return $receivedAt === null ? null : CarbonImmutable::parse($receivedAt);
    }

    public function providerEventCountSince(CarbonInterface $since): int
    {
        return ProviderEvent::query()->where('received_at', '>=', $since)->count();
    }

    public function latestProviderGenerationAt(CarbonInterface $since, ?string $fingerprint): ?CarbonInterface
    {
        if ($fingerprint === null) {
            return null;
        }

        $latest = Generation::query()
            ->where('provider_key_fingerprint', $fingerprint)
            ->where('created_at', '>=', $since)
            ->whereNotNull('provider_generation_id')
            ->max('created_at');

        return $latest === null ? null : CarbonImmutable::parse($latest);
    }

    public function webhookCoverage(CarbonInterface $since, ?string $fingerprint): array
    {
        if ($fingerprint === null) {
            return ['generations' => 0, 'with_events' => 0];
        }

        $generations = Generation::query()
            ->where('provider_key_fingerprint', $fingerprint)
            ->where('created_at', '>=', $since)
            ->whereNotNull('provider_generation_id');

        $total = (clone $generations)->count();

        $withEvents = (clone $generations)
            ->whereExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('provider_events')
                    ->whereColumn('provider_events.provider_generation_id', 'generations.provider_generation_id');
            })
            ->count();

        return ['generations' => $total, 'with_events' => $withEvents];
    }
}
