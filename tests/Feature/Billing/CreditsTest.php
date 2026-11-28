<?php

namespace Tests\Feature\Billing;

use App\Domain\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
