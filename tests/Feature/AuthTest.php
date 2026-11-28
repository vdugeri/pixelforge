<?php

namespace Tests\Feature;

use App\Domain\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function guests_are_redirected_to_login(): void
    {
        $this->get('/generations')->assertRedirect('/login');
    }

    #[Test]
    public function registration_creates_a_user_with_welcome_credit(): void
    {
        $response = $this->post('/register', [
            'name' => 'New User',
            'email' => 'new@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertRedirect('/generations');

        $user = User::query()->where('email', 'new@example.com')->firstOrFail();

        $this->assertSame(5_000_000_000, $user->credit_balance_nano_usd);
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('ledger_entries', [
            'user_id' => $user->id,
            'type' => 'credit_purchase',
            'amount_nano_usd' => 5_000_000_000,
        ]);
    }

    #[Test]
    public function a_user_can_sign_in_and_out(): void
    {
        $user = User::factory()->create([
            'email' => 'demo@example.com',
            'password' => 'password',
        ]);

        $this->post('/login', [
            'email' => 'demo@example.com',
            'password' => 'password',
        ])->assertRedirect('/generations');

        $this->assertAuthenticatedAs($user);

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    #[Test]
    public function invalid_credentials_are_rejected(): void
    {
        User::factory()->create([
            'email' => 'demo@example.com',
            'password' => 'password',
        ]);

        $this->post('/login', [
            'email' => 'demo@example.com',
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }
}
