<?php

namespace Tests\Feature\Billing;

use App\Domain\Billing\Exceptions\InsufficientCreditException;
use App\Domain\Billing\Models\LedgerEntry;
use App\Domain\Billing\Services\BillingService;
use App\Domain\Billing\ValueObjects\NanoUsd;
use App\Domain\Generation\Enums\GenerationStatus;
use App\Domain\Generation\Models\Generation;
use App\Domain\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BillingTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function settling_twice_records_one_charge_and_debits_once(): void
    {
        $user = User::factory()->create(['credit_balance_nano_usd' => 1_000_000_000]);
        $generation = $this->generation($user, [
            'status' => GenerationStatus::Succeeded,
            'actual_provider_cost_nano_usd' => 80_000_000,
            'actual_user_cost_nano_usd' => 100_000_000,
        ]);

        $billing = app(BillingService::class);
        $billing->settleGeneration($generation);
        $billing->settleGeneration($generation);

        $this->assertSame(1, LedgerEntry::query()->where('generation_id', $generation->id)->count());
        $this->assertDatabaseHas('ledger_entries', [
            'generation_id' => $generation->id,
            'amount_nano_usd' => -100_000_000,
        ]);
        $this->assertSame(900_000_000, $user->fresh()->credit_balance_nano_usd);
    }

    #[Test]
    public function it_reserves_a_hold_and_blocks_unaffordable_generations(): void
    {
        $user = User::factory()->create(['credit_balance_nano_usd' => 100_000_000]);
        $generation = $this->generation($user);

        $billing = app(BillingService::class);
        $billing->holdForGeneration($generation, NanoUsd::fromNano(75_000_000));

        $this->assertSame(25_000_000, $billing->available($user->fresh())->value);

        $second = $this->generation($user);

        $this->expectException(InsufficientCreditException::class);
        $billing->holdForGeneration($second, NanoUsd::fromNano(50_000_000));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function generation(User $user, array $overrides = []): Generation
    {
        return Generation::query()->create(array_merge([
            'reference' => (string) Str::ulid(),
            'user_id' => $user->id,
            'prompt' => 'test',
            'size' => '1024x1024',
            'quality' => 'low',
            'reference_image_urls' => [],
            'status' => GenerationStatus::Queued,
            'estimated_provider_cost_nano_usd' => 80_000_000,
            'estimated_user_cost_nano_usd' => 100_000_000,
        ], $overrides));
    }
}
