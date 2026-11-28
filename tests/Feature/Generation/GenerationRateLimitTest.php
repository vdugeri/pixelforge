<?php

namespace Tests\Feature\Generation;

use App\Domain\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class GenerationRateLimitTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        config([
            'generation.rate_limits.create_per_minute' => 1,
            'generation.rate_limits.estimate_per_minute' => 1,
        ]);
    }

    #[Test]
    public function the_create_limit_returns_a_friendly_error_and_is_scoped_per_user(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/generations', [])->assertRedirect();

        $this->actingAs($user)->post('/generations', [])
            ->assertRedirect()
            ->assertSessionHasErrors('throttle');

        $other = User::factory()->create();
        $this->actingAs($other)->post('/generations', [])->assertRedirect();

        $this->assertFalse((bool) optional(session('errors'))->has('throttle'));
    }

    #[Test]
    public function the_estimate_limit_returns_json_with_a_retry_message(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson('/generations/estimate', [])
            ->assertUnprocessable();

        $this->actingAs($user)
            ->postJson('/generations/estimate', [])
            ->assertStatus(429)
            ->assertJsonStructure(['message']);
    }
}
