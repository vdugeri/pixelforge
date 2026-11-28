<?php

namespace Tests\Feature\Billing;

use App\Domain\Billing\Enums\CreditHoldStatus;
use App\Domain\Billing\Models\CreditHold;
use App\Domain\Generation\Models\Generation;
use App\Domain\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CreditsTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_credits_page_shows_balance_presets_and_ledger(): void
    {
        $user = User::factory()->create(['credit_balance_nano_usd' => 5_000_000_000]);

        $this->actingAs($user)
            ->get('/credits')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Billing/Credits')
                ->where('balance.balance_nano_usd', 5_000_000_000)
                ->has('presets', 3));
    }

    #[Test]
    public function a_fake_purchase_adds_credit_and_a_ledger_entry(): void
    {
        $user = User::factory()->create(['credit_balance_nano_usd' => 0]);

        $this->actingAs($user)
            ->post('/credits/purchase', ['amount_nano_usd' => 10_000_000_000])
            ->assertRedirect('/credits');

        $this->assertSame(10_000_000_000, $user->fresh()->credit_balance_nano_usd);
        $this->assertDatabaseHas('ledger_entries', [
            'user_id' => $user->id,
            'type' => 'credit_purchase',
            'amount_nano_usd' => 10_000_000_000,
        ]);
    }

    #[Test]
    public function purchases_must_use_a_preset_amount(): void
    {
        $user = User::factory()->create(['credit_balance_nano_usd' => 0]);

        $this->actingAs($user)
            ->post('/credits/purchase', ['amount_nano_usd' => 123])
            ->assertSessionHasErrors('amount_nano_usd');

        $this->assertSame(0, $user->fresh()->credit_balance_nano_usd);
    }

    #[Test]
    public function the_shared_header_credit_is_available_credit_not_raw_balance(): void
    {
        $user = User::factory()->create(['credit_balance_nano_usd' => 5_000_000_000]);
        $generation = Generation::query()->create([
            'reference' => (string) Str::ulid(),
            'user_id' => $user->id,
            'prompt' => 'p',
            'size' => '1024x1024',
            'quality' => 'low',
            'reference_image_urls' => [],
            'status' => 'queued',
            'estimated_provider_cost_nano_usd' => 100,
            'estimated_user_cost_nano_usd' => 1_200_000_000,
        ]);

        CreditHold::query()->create([
            'user_id' => $user->id,
            'generation_id' => $generation->id,
            'amount_nano_usd' => 1_200_000_000,
            'status' => CreditHoldStatus::Active,
        ]);

        $this->actingAs($user)
            ->get('/credits')
            ->assertInertia(fn ($page) => $page
                ->where('auth.user.credit_balance_nano_usd', 5_000_000_000)
                ->where('auth.user.available_credit_nano_usd', 3_800_000_000));
    }
}
