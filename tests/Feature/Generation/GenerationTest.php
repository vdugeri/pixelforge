<?php

namespace Tests\Feature\Generation;

use App\Domain\Generation\Jobs\SubmitGenerationJob;
use App\Domain\Generation\Models\Generation;
use App\Domain\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PixelforgeFixtures;
use Tests\TestCase;

class GenerationTest extends TestCase
{
    use PixelforgeFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    private function fakePricing(): void
    {
        Http::fake([
            'pixelforge.promptedit.dev/v1/pricing' => Http::response($this->pricingPayload(), 200),
        ]);
    }

    #[Test]
    public function it_returns_a_conservative_estimate(): void
    {
        $this->fakePricing();

        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/generations/estimate', [
            'prompt' => str_repeat('x', 400),
            'size' => '1536x1024',
            'quality' => 'high',
            'reference_image_urls' => [
                'https://example.com/a.png',
                'https://example.com/b.png',
            ],
        ]);

        $response->assertOk();
        $response->assertJsonPath('data.estimated_provider_cost_nano_usd', 373_875_000);
        $response->assertJsonPath('data.estimated_user_cost_nano_usd', 467_343_750);
        $response->assertJsonPath('data.tokens.input_text_tokens', 115);
        $response->assertJsonPath('data.tokens.input_image_tokens', 1530);
    }

    #[Test]
    public function estimate_requires_authentication(): void
    {
        $this->postJson('/generations/estimate', [
            'prompt' => 'hello',
            'size' => '1024x1024',
            'quality' => 'low',
        ])->assertUnauthorized();
    }

    #[Test]
    public function submitting_creates_a_queued_generation_and_dispatches_the_job(): void
    {
        $this->fakePricing();
        Queue::fake();

        $user = User::factory()->create([
            'credit_balance_nano_usd' => 5_000_000_000,
        ]);

        $response = $this->actingAs($user)->post('/generations', [
            'prompt' => 'A lighthouse on a cliff [succeed]',
            'size' => '1024x1024',
            'quality' => 'low',
            'reference_image_urls' => ['https://example.com/style.png'],
        ]);

        $response->assertRedirect('/studio');

        $generation = Generation::query()->firstOrFail();

        $this->assertSame('queued', $generation->status->value);
        $this->assertSame(26, strlen($generation->reference));
        $this->assertCount(1, $generation->reference_image_urls);
        $this->assertGreaterThan(0, $generation->estimated_user_cost_nano_usd);

        $this->assertDatabaseHas('credit_holds', [
            'generation_id' => $generation->id,
            'status' => 'active',
        ]);

        Queue::assertPushed(SubmitGenerationJob::class, function (SubmitGenerationJob $job) use ($generation): bool {
            return $job->generationId === $generation->id;
        });
    }

    #[Test]
    public function it_blocks_generations_the_user_cannot_afford(): void
    {
        $this->fakePricing();
        Queue::fake();

        $user = User::factory()->create(['credit_balance_nano_usd' => 0]);

        $this->actingAs($user)->post('/generations', [
            'prompt' => 'A lighthouse',
            'size' => '1024x1024',
            'quality' => 'low',
        ])->assertSessionHasErrors('credits');

        $this->assertDatabaseCount('generations', 0);
        Queue::assertNothingPushed();
    }

    #[Test]
    public function it_validates_the_prompt_and_reference_limit(): void
    {
        $user = User::factory()->create(['credit_balance_nano_usd' => 5_000_000_000]);

        $this->actingAs($user)->post('/generations', [
            'prompt' => str_repeat('x', 4001),
            'size' => '999x999',
            'quality' => 'ultra',
            'reference_image_urls' => [
                'https://example.com/1.png',
                'https://example.com/2.png',
                'https://example.com/3.png',
                'https://example.com/4.png',
                'https://example.com/5.png',
            ],
        ])->assertSessionHasErrors(['prompt', 'size', 'quality', 'reference_image_urls']);
    }

    #[Test]
    public function a_missing_api_key_fails_the_generation_without_charging(): void
    {
        $this->fakePricing();

        config([
            'queue.default' => 'sync',
            'pixelforge.api_key' => '',
        ]);

        $user = User::factory()->create(['credit_balance_nano_usd' => 1_000_000_000]);

        $this->actingAs($user)->post('/generations', [
            'prompt' => 'A lighthouse [succeed]',
            'size' => '1024x1024',
            'quality' => 'low',
        ])->assertRedirect('/studio');

        $generation = Generation::query()->firstOrFail();

        $this->assertSame('failed', $generation->status->value);
        $this->assertSame('missing_api_key', $generation->failure_code);
        $this->assertSame(0, $generation->actual_user_cost_nano_usd);
        $this->assertSame(0, $generation->actual_provider_cost_nano_usd);
        $this->assertDatabaseCount('ledger_entries', 0);
        $this->assertSame(1_000_000_000, $user->fresh()->credit_balance_nano_usd);
        $this->assertDatabaseHas('credit_holds', [
            'generation_id' => $generation->id,
            'status' => 'released',
        ]);
    }

    #[Test]
    public function pricing_failures_block_the_estimate_with_a_503(): void
    {
        Cache::flush();

        Http::fake([
            'pixelforge.promptedit.dev/v1/pricing' => Http::response([
                'error' => ['code' => 'overloaded', 'message' => 'Overloaded'],
            ], 503),
        ]);

        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/generations/estimate', [
            'prompt' => 'hello',
            'size' => '1024x1024',
            'quality' => 'low',
        ])->assertStatus(503);
    }

    #[Test]
    public function history_returns_paginated_generations_for_the_user(): void
    {
        $user = User::factory()->create();

        Generation::query()->create([
            'reference' => (string) Str::ulid(),
            'user_id' => $user->id,
            'prompt' => 'My prompt',
            'size' => '1024x1024',
            'quality' => 'low',
            'reference_image_urls' => [],
            'status' => 'queued',
            'estimated_provider_cost_nano_usd' => 100,
            'estimated_user_cost_nano_usd' => 125,
        ]);

        $this->actingAs($user)
            ->get('/studio')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Studio/Index')
                ->where('generations.meta.total', 1)
                ->where('generations.data.0.status', 'queued')
                ->where('generations.data.0.prompt', 'My prompt'));
    }

    #[Test]
    public function history_is_scoped_to_the_signed_in_user(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        Generation::query()->create([
            'reference' => (string) Str::ulid(),
            'user_id' => $other->id,
            'prompt' => 'Someone else prompt',
            'size' => '1024x1024',
            'quality' => 'low',
            'reference_image_urls' => [],
            'status' => 'queued',
            'estimated_provider_cost_nano_usd' => 100,
            'estimated_user_cost_nano_usd' => 125,
        ]);

        $this->actingAs($user)
            ->get('/studio')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Studio/Index')
                ->where('generations.data', [])
                ->where('hasActiveGenerations', false));
    }

    #[Test]
    public function a_bad_reference_url_gets_a_readable_message_on_its_own_field(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/generations', [
            'prompt' => 'A lighthouse',
            'size' => '1024x1024',
            'quality' => 'low',
            'reference_image_urls' => ['https://example.com/ok.png', 'not a url'],
        ])->assertSessionHasErrors([
            'reference_image_urls.1' => 'Enter a valid http(s) image URL.',
        ]);
    }

    #[Test]
    public function the_estimate_includes_a_price_range_for_every_quality(): void
    {
        $this->fakePricing();

        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/generations/estimate', [
            'prompt' => str_repeat('x', 400),
            'size' => '1536x1024',
            'quality' => 'high',
            'reference_image_urls' => ['https://example.com/a.png', 'https://example.com/b.png'],
        ]);

        $response->assertOk();
        $response->assertJsonPath('range.min_user_cost_nano_usd', 357_781_250);
        $response->assertJsonPath('range.max_user_cost_nano_usd', 467_343_750);
        $response->assertJsonPath('quality_options.low.min_user_cost_nano_usd', 40_656_250);
        $response->assertJsonPath('quality_options.low.max_user_cost_nano_usd', 48_656_250);
        $response->assertJsonPath('quality_options.medium.min_user_cost_nano_usd', 105_281_250);
        $response->assertJsonPath('quality_options.medium.max_user_cost_nano_usd', 133_593_750);
        $response->assertJsonPath('quality_options.high.max_user_cost_nano_usd', 467_343_750);
    }

    #[Test]
    public function the_studio_page_lists_generations_and_whether_the_provider_accepted_them(): void
    {
        $user = User::factory()->create(['credit_balance_nano_usd' => 5_000_000_000]);

        foreach ([null => 'Not yet submitted', 'gen_1' => 'Accepted'] as $providerId => $prompt) {
            Generation::query()->create([
                'reference' => (string) Str::ulid(),
                'user_id' => $user->id,
                'prompt' => $prompt,
                'size' => '1024x1536',
                'quality' => 'low',
                'reference_image_urls' => [],
                'status' => 'queued',
                'provider_generation_id' => $providerId === '' ? null : $providerId,
                'estimated_provider_cost_nano_usd' => 100,
                'estimated_user_cost_nano_usd' => 125,
            ]);
        }

        $this->actingAs($user)
            ->get('/studio')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Studio/Index')
                ->where('hasActiveGenerations', true)
                ->where('balance.available_nano_usd', 5_000_000_000)
                ->has('options.sizes', 3)
                ->has('generations.data', 2)
                ->where('generations.data.0.prompt', 'Accepted')
                ->where('generations.data.0.accepted_by_provider', true)
                ->where('generations.data.1.accepted_by_provider', false));
    }

    #[Test]
    public function the_studio_requires_authentication(): void
    {
        $this->get('/studio')->assertRedirect('/login');
    }

    #[Test]
    public function submitting_returns_to_the_studio(): void
    {
        $this->fakePricing();
        Queue::fake();

        $user = User::factory()->create(['credit_balance_nano_usd' => 5_000_000_000]);

        $this->actingAs($user)->post('/generations', [
            'prompt' => 'A lighthouse',
            'size' => '1024x1024',
            'quality' => 'low',
        ])->assertRedirect('/studio');
    }

    #[Test]
    public function the_old_history_and_create_urls_redirect_to_the_studio(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/generations')->assertRedirect('/studio');
        $this->actingAs($user)->get('/generations/create')->assertRedirect('/studio');
    }

    #[Test]
    public function the_old_urls_still_require_a_login(): void
    {
        $this->get('/generations')->assertRedirect('/login');
        $this->get('/generations/create')->assertRedirect('/login');
    }

    #[Test]
    public function the_home_page_redirects_to_the_studio(): void
    {
        $this->get('/')->assertRedirect('/studio');
    }
}
