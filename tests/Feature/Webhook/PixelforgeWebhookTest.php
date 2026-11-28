<?php

namespace Tests\Feature\Webhook;

use App\Domain\Billing\Models\LedgerEntry;
use App\Domain\Billing\Services\BillingService;
use App\Domain\Billing\ValueObjects\NanoUsd;
use App\Domain\Generation\Enums\GenerationStatus;
use App\Domain\Generation\Models\Generation;
use App\Domain\Identity\Models\User;
use App\Domain\Pixelforge\Models\ProviderEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PixelforgeFixtures;
use Tests\TestCase;

class PixelforgeWebhookTest extends TestCase
{
    use PixelforgeFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['queue.default' => 'sync']);
    }

    #[Test]
    public function it_rejects_invalid_and_stale_signatures(): void
    {
        $payload = $this->webhookEvent('generation.succeeded', $this->succeededGenerationPayload(), 'evt_bad_1');

        $signed = $this->signedWebhook($payload);
        $headers = $this->transformHeadersToServerVars($signed['headers']);
        $headers['HTTP_PIXELFORGE_SIGNATURE'] = 't='.time().',v1=deadbeef';

        $this->call('POST', '/webhooks/pixelforge', [], [], [], $headers, $signed['body'])
            ->assertStatus(400);

        $stale = $this->signedWebhook($payload, time() - 301);

        $this->call(
            'POST',
            '/webhooks/pixelforge',
            [],
            [],
            [],
            $this->transformHeadersToServerVars($stale['headers']),
            $stale['body'],
        )->assertStatus(400);

        $this->assertDatabaseCount('provider_events', 0);
    }

    #[Test]
    public function a_successful_event_charges_exactly_once_even_when_delivered_twice(): void
    {
        $user = User::factory()->create(['credit_balance_nano_usd' => 1_000_000_000]);
        $generation = $this->makeGeneration($user);
        $this->hold($generation, $user, 125_000_000);

        $event = $this->webhookEvent(
            'generation.succeeded',
            $this->succeededGenerationPayload($this->generationMetadata($generation)),
            'evt_success_1',
        );

        $this->postWebhook($event)->assertNoContent();

        $generation->refresh();

        $this->assertSame(GenerationStatus::Succeeded, $generation->status);
        $this->assertSame(305_510_000, $generation->actual_provider_cost_nano_usd);
        $this->assertSame(381_887_500, $generation->actual_user_cost_nano_usd);
        $this->assertSame(10_411, $generation->total_tokens);
        $this->assertSame(618_112_500, $user->fresh()->credit_balance_nano_usd);
        $this->assertDatabaseCount('provider_events', 1);
        $this->assertDatabaseHas('ledger_entries', [
            'generation_id' => $generation->id,
            'type' => 'generation_charge',
            'amount_nano_usd' => -381_887_500,
        ]);
        $this->assertDatabaseHas('credit_holds', [
            'generation_id' => $generation->id,
            'status' => 'captured',
        ]);

        // Duplicate delivery: same event id must be ignored entirely.
        $this->postWebhook($event)->assertNoContent();

        $this->assertSame(1, ProviderEvent::query()->count());
        $this->assertSame(1, LedgerEntry::query()->where('generation_id', $generation->id)->count());
        $this->assertSame(618_112_500, $user->fresh()->credit_balance_nano_usd);
    }

    #[Test]
    public function out_of_order_processing_events_never_regress_a_terminal_generation(): void
    {
        $user = User::factory()->create(['credit_balance_nano_usd' => 1_000_000_000]);
        $generation = $this->makeGeneration($user);

        $this->postWebhook($this->webhookEvent(
            'generation.succeeded',
            $this->succeededGenerationPayload($this->generationMetadata($generation)),
            'evt_first',
        ))->assertNoContent();

        $processing = $this->generationPayload([
            ...$this->generationMetadata($generation),
            'status' => 'processing',
            'started_at' => '2026-11-28T10:00:01Z',
        ]);

        $this->postWebhook($this->webhookEvent(
            'generation.processing',
            $processing,
            'evt_late_processing',
        ))->assertNoContent();

        $generation->refresh();

        $this->assertSame(GenerationStatus::Succeeded, $generation->status);
        $this->assertSame(1, LedgerEntry::query()->where('generation_id', $generation->id)->count());
    }

    #[Test]
    public function failed_generations_cost_nothing_and_release_their_hold(): void
    {
        $user = User::factory()->create(['credit_balance_nano_usd' => 1_000_000_000]);
        $generation = $this->makeGeneration($user);
        $this->hold($generation, $user, 125_000_000);

        $this->postWebhook($this->webhookEvent(
            'generation.failed',
            $this->failedGenerationPayload($this->generationMetadata($generation)),
            'evt_failed_1',
        ))->assertNoContent();

        $generation->refresh();

        $this->assertSame(GenerationStatus::Failed, $generation->status);
        $this->assertSame(0, $generation->actual_provider_cost_nano_usd);
        $this->assertSame(0, $generation->actual_user_cost_nano_usd);
        $this->assertSame('generation_failed', $generation->failure_code);
        $this->assertDatabaseCount('ledger_entries', 0);
        $this->assertSame(1_000_000_000, $user->fresh()->credit_balance_nano_usd);
        $this->assertDatabaseHas('credit_holds', [
            'generation_id' => $generation->id,
            'status' => 'released',
        ]);

        // A conflicting success after a terminal failure must not charge.
        $this->postWebhook($this->webhookEvent(
            'generation.succeeded',
            $this->succeededGenerationPayload($this->generationMetadata($generation)),
            'evt_conflicting_success',
        ))->assertNoContent();

        $this->assertSame(GenerationStatus::Failed, $generation->fresh()->status);
        $this->assertDatabaseCount('ledger_entries', 0);
    }

    #[Test]
    public function an_event_with_a_conflicting_provider_id_is_not_applied(): void
    {
        $user = User::factory()->create(['credit_balance_nano_usd' => 1_000_000_000]);
        $generation = $this->makeGeneration($user);

        $this->postWebhook($this->webhookEvent(
            'generation.succeeded',
            $this->succeededGenerationPayload([
                ...$this->generationMetadata($generation),
                'id' => 'gen_someone_else',
            ]),
            'evt_conflicting_provider_id',
        ))->assertNoContent();

        $generation->refresh();

        $this->assertSame('gen_test_1', $generation->provider_generation_id);
        $this->assertSame(GenerationStatus::Queued, $generation->status);
        $this->assertNull($generation->actual_user_cost_nano_usd);
        $this->assertDatabaseCount('ledger_entries', 0);
        $this->assertSame(1_000_000_000, $user->fresh()->credit_balance_nano_usd);
    }

    #[Test]
    public function an_event_can_arrive_before_the_create_response_is_saved(): void
    {
        $user = User::factory()->create(['credit_balance_nano_usd' => 1_000_000_000]);
        $generation = $this->makeGeneration($user, [
            'provider_generation_id' => null,
            'provider_rates' => null,
        ]);

        $payload = $this->succeededGenerationPayload([
            'id' => 'gen_before_response',
            'metadata' => ['reference' => $generation->reference],
        ]);

        $this->postWebhook($this->webhookEvent(
            'generation.succeeded',
            $payload,
            'evt_before_response',
        ))->assertNoContent();

        $generation->refresh();

        $this->assertSame('gen_before_response', $generation->provider_generation_id);
        $this->assertSame(GenerationStatus::Succeeded, $generation->status);
        $this->assertNotNull($generation->provider_rates);
        $this->assertSame(305_510_000, $generation->actual_provider_cost_nano_usd);
        $this->assertDatabaseCount('ledger_entries', 1);
    }

    #[Test]
    public function a_replayed_success_with_a_new_event_id_is_still_charged_once(): void
    {
        $user = User::factory()->create(['credit_balance_nano_usd' => 1_000_000_000]);
        $generation = $this->makeGeneration($user);

        $payload = $this->succeededGenerationPayload($this->generationMetadata($generation));

        $this->postWebhook($this->webhookEvent('generation.succeeded', $payload, 'evt_replay_1'))
            ->assertNoContent();
        $this->postWebhook($this->webhookEvent('generation.succeeded', $payload, 'evt_replay_2'))
            ->assertNoContent();

        $this->assertSame(2, ProviderEvent::query()->count());
        $this->assertSame(1, LedgerEntry::query()->where('generation_id', $generation->id)->count());
    }

    #[Test]
    public function ping_events_are_acknowledged_and_ignored(): void
    {
        $user = User::factory()->create();
        $generation = $this->makeGeneration($user);

        $this->postWebhook($this->webhookEvent(
            'ping',
            $this->generationPayload($this->generationMetadata($generation)),
            'evt_ping_1',
        ))->assertNoContent();

        $this->assertNotNull(ProviderEvent::query()->firstOrFail()->processed_at);
        $this->assertSame(GenerationStatus::Queued, $generation->fresh()->status);
    }

    /**
     * @return array<string, mixed>
     */
    private function generationMetadata(Generation $generation): array
    {
        return [
            'id' => $generation->provider_generation_id,
            'metadata' => ['reference' => $generation->reference],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeGeneration(User $user, array $overrides = []): Generation
    {
        return Generation::query()->create(array_merge([
            'reference' => (string) Str::ulid(),
            'user_id' => $user->id,
            'prompt' => 'A test prompt [succeed]',
            'size' => '1024x1024',
            'quality' => 'medium',
            'reference_image_urls' => [],
            'status' => GenerationStatus::Queued,
            'provider_generation_id' => 'gen_test_1',
            'provider_rates' => $this->pricingPayload()['rates'],
            'estimated_provider_cost_nano_usd' => 100_000_000,
            'estimated_user_cost_nano_usd' => 125_000_000,
        ], $overrides));
    }

    private function hold(Generation $generation, User $user, int $amount): void
    {
        app(BillingService::class)->holdForGeneration($generation, NanoUsd::fromNano($amount));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function postWebhook(array $payload): TestResponse
    {
        $signed = $this->signedWebhook($payload);

        return $this->call(
            'POST',
            '/webhooks/pixelforge',
            [],
            [],
            [],
            $this->transformHeadersToServerVars($signed['headers']),
            $signed['body'],
        );
    }
}
