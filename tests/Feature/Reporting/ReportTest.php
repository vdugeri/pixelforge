<?php

namespace Tests\Feature\Reporting;

use App\Domain\Billing\Enums\LedgerEntryType;
use App\Domain\Billing\Models\LedgerEntry;
use App\Domain\Billing\ValueObjects\NanoUsd;
use App\Domain\Generation\Enums\GenerationStatus;
use App\Domain\Generation\Models\Generation;
use App\Domain\Identity\Models\User;
use App\Domain\Pixelforge\Data\UsageDay;
use App\Domain\Reporting\Repositories\ProviderUsageRepository;
use App\Domain\Reporting\Services\ReportService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_builds_daily_revenue_provider_cost_and_profit(): void
    {
        $today = CarbonImmutable::today();
        $user = User::factory()->create();

        Generation::query()->create([
            'reference' => (string) Str::ulid(),
            'user_id' => $user->id,
            'prompt' => 'test',
            'size' => '1024x1024',
            'quality' => 'medium',
            'reference_image_urls' => [],
            'status' => GenerationStatus::Succeeded,
            'estimated_provider_cost_nano_usd' => 100_000_000,
            'estimated_user_cost_nano_usd' => 125_000_000,
            'actual_provider_cost_nano_usd' => 100_000_000,
            'actual_user_cost_nano_usd' => 125_000_000,
            'input_text_tokens' => 12,
            'input_image_tokens' => 765,
            'output_tokens' => 6450,
            'reasoning_tokens' => 3184,
            'total_tokens' => 10_411,
            'completed_at' => now(),
        ]);

        LedgerEntry::query()->create([
            'user_id' => $user->id,
            'generation_id' => Generation::query()->firstOrFail()->id,
            'type' => LedgerEntryType::GenerationCharge,
            'amount_nano_usd' => -125_000_000,
            'description' => 'Generation charge',
            'created_at' => now(),
        ]);

        app(ProviderUsageRepository::class)->upsert(new UsageDay(
            date: $today,
            generations: 1,
            inputTextTokens: 12,
            inputImageTokens: 765,
            outputTokens: 6450,
            reasoningTokens: 3184,
            costUsd: '0.100000000',
            costNanoUsd: NanoUsd::fromUsdString('0.100000000'),
        ));

        $report = app(ReportService::class)->build($today, $today);

        $this->assertCount(1, $report['days']);
        $this->assertSame(125_000_000, $report['days'][0]['revenue_nano_usd']);
        $this->assertSame(100_000_000, $report['days'][0]['provider_cost_usage_nano_usd']);
        $this->assertSame(100_000_000, $report['days'][0]['provider_cost_local_nano_usd']);
        $this->assertSame(25_000_000, $report['days'][0]['profit_nano_usd']);
        $this->assertSame(0, $report['reconciliation']['provider_cost_delta_nano_usd']);
        $this->assertTrue($report['reconciliation']['tokens_match']);
        $this->assertSame(20.0, $report['totals']['margin_percent']);
        $this->assertCount(1, $report['per_user']);
        $this->assertSame(125_000_000, $report['per_user'][0]['revenue_nano_usd']);
        $this->assertSame(100_000_000, $report['per_user'][0]['provider_cost_nano_usd']);
    }
}
