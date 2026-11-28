<?php

namespace Tests\Feature\Reporting;

use App\Domain\Billing\Enums\LedgerEntryType;
use App\Domain\Billing\Models\LedgerEntry;
use App\Domain\Billing\ValueObjects\NanoUsd;
use App\Domain\Generation\Enums\GenerationStatus;
use App\Domain\Generation\Models\Generation;
use App\Domain\Identity\Models\User;
use App\Domain\Pixelforge\Data\UsageDay;
use App\Domain\Pixelforge\Support\KeyFingerprint;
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
        config(['pixelforge.api_key' => 'test-key']);

        $user = User::factory()->create();
        $generation = $this->makeGeneration($user, KeyFingerprint::current(), [
            'actual_provider_cost_nano_usd' => 100_000_000,
            'actual_user_cost_nano_usd' => 125_000_000,
        ]);

        $this->charge($user, $generation, 125_000_000);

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
        $this->assertSame(100_000_000, $report['days'][0]['provider_cost_local_current_key_nano_usd']);
        $this->assertSame(0, $report['days'][0]['provider_cost_other_keys_nano_usd']);
        $this->assertSame(25_000_000, $report['days'][0]['profit_nano_usd']);
        $this->assertSame(0, $report['reconciliation']['provider_cost_delta_nano_usd']);
        $this->assertTrue($report['reconciliation']['tokens_match']);
        $this->assertSame(0, $report['reconciliation']['other_keys']['generations']);
        $this->assertSame(20.0, $report['totals']['margin_percent']);
        $this->assertCount(1, $report['per_user']);
        $this->assertSame(125_000_000, $report['per_user'][0]['revenue_nano_usd']);
        $this->assertSame(100_000_000, $report['per_user'][0]['provider_cost_nano_usd']);
    }

    #[Test]
    public function it_excludes_generations_from_retired_keys_from_reconciliation(): void
    {
        $today = CarbonImmutable::today();
        config(['pixelforge.api_key' => 'current-key']);

        $user = User::factory()->create();

        $current = $this->makeGeneration($user, KeyFingerprint::current(), [
            'actual_provider_cost_nano_usd' => 100_000_000,
            'actual_user_cost_nano_usd' => 125_000_000,
        ]);

        $retired = $this->makeGeneration($user, 'retired00001', [
            'actual_provider_cost_nano_usd' => 50_000_000,
            'actual_user_cost_nano_usd' => 62_500_000,
        ]);

        $this->charge($user, $current, 125_000_000);
        $this->charge($user, $retired, 62_500_000);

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

        $this->assertSame(187_500_000, $report['totals']['revenue_nano_usd']);
        $this->assertSame(150_000_000, $report['totals']['provider_cost_local_nano_usd']);
        $this->assertSame(100_000_000, $report['totals']['provider_cost_local_current_key_nano_usd']);
        $this->assertSame(50_000_000, $report['totals']['provider_cost_other_keys_nano_usd']);
        $this->assertSame(37_500_000, $report['totals']['profit_nano_usd']);
        $this->assertSame(0, $report['reconciliation']['provider_cost_delta_nano_usd']);
        $this->assertTrue($report['reconciliation']['tokens_match']);
        $this->assertSame(1, $report['reconciliation']['other_keys']['generations']);
        $this->assertSame(50_000_000, $report['reconciliation']['other_keys']['provider_cost_nano_usd']);
        $this->assertSame(KeyFingerprint::current(), $report['reconciliation']['current_key_fingerprint']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeGeneration(User $user, ?string $fingerprint, array $overrides = []): Generation
    {
        return Generation::query()->create(array_merge([
            'reference' => (string) Str::ulid(),
            'user_id' => $user->id,
            'prompt' => 'test',
            'size' => '1024x1024',
            'quality' => 'medium',
            'reference_image_urls' => [],
            'status' => GenerationStatus::Succeeded,
            'provider_key_fingerprint' => $fingerprint,
            'estimated_provider_cost_nano_usd' => 100_000_000,
            'estimated_user_cost_nano_usd' => 125_000_000,
            'input_text_tokens' => 12,
            'input_image_tokens' => 765,
            'output_tokens' => 6450,
            'reasoning_tokens' => 3184,
            'total_tokens' => 10_411,
            'completed_at' => now(),
        ], $overrides));
    }

    private function charge(User $user, Generation $generation, int $amount): void
    {
        LedgerEntry::query()->create([
            'user_id' => $user->id,
            'generation_id' => $generation->id,
            'type' => LedgerEntryType::GenerationCharge,
            'amount_nano_usd' => -$amount,
            'description' => 'Generation charge',
            'created_at' => now(),
        ]);
    }
}
