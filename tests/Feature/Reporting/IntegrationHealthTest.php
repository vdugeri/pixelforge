<?php

namespace Tests\Feature\Reporting;

use App\Domain\Generation\Enums\GenerationStatus;
use App\Domain\Generation\Models\Generation;
use App\Domain\Identity\Models\User;
use App\Domain\Pixelforge\Models\ProviderEvent;
use App\Domain\Pixelforge\Support\KeyFingerprint;
use App\Domain\Reporting\Services\IntegrationHealthService;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class IntegrationHealthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'pixelforge.api_key' => 'test-key',
            'pixelforge.webhook_secret' => 'whsec_test',
        ]);
    }

    #[Test]
    public function it_flags_generations_whose_webhooks_never_arrived(): void
    {
        $this->makeGeneration('gen_health_1', now()->subMinutes(15));

        $snapshot = app(IntegrationHealthService::class)->snapshot();

        $this->assertFalse($snapshot['webhook_healthy']);
        $this->assertTrue($snapshot['webhook_stale']);
        $this->assertSame(KeyFingerprint::current(), $snapshot['key_fingerprint']);
        $this->assertSame(1, $snapshot['generations_last_24h']);
        $this->assertSame(0, $snapshot['generations_with_events_last_24h']);
        $this->assertSame(0, $snapshot['events_last_24h']);
        $this->assertStringEndsWith('/webhooks/pixelforge', (string) $snapshot['expected_webhook_url']);

        $this->artisan('pixelforge:doctor')->assertExitCode(1);
    }

    #[Test]
    public function it_stays_healthy_when_an_event_arrives_after_the_generation(): void
    {
        $this->makeGeneration('gen_health_2', now()->subMinutes(15));

        ProviderEvent::query()->create([
            'provider_event_id' => 'evt_health_1',
            'type' => 'generation.succeeded',
            'provider_generation_id' => 'gen_health_2',
            'generation_reference' => null,
            'delivery_attempt' => 1,
            'payload' => [],
            'received_at' => now()->subMinutes(14),
        ]);

        $snapshot = app(IntegrationHealthService::class)->snapshot();

        $this->assertTrue($snapshot['webhook_healthy']);
        $this->assertFalse($snapshot['webhook_stale']);
        $this->assertSame(1, $snapshot['events_last_24h']);
        $this->assertSame(1, $snapshot['generations_with_events_last_24h']);
        $this->assertNotNull($snapshot['last_event_received_at']);

        $this->artisan('pixelforge:doctor')->assertExitCode(0);
    }

    private function makeGeneration(string $providerGenerationId, CarbonInterface $createdAt): Generation
    {
        $generation = Generation::query()->create([
            'reference' => (string) Str::ulid(),
            'user_id' => User::factory()->create()->id,
            'prompt' => 'test',
            'size' => '1024x1024',
            'quality' => 'medium',
            'reference_image_urls' => [],
            'status' => GenerationStatus::Succeeded,
            'provider_generation_id' => $providerGenerationId,
            'provider_key_fingerprint' => KeyFingerprint::current(),
            'estimated_provider_cost_nano_usd' => 100_000_000,
            'estimated_user_cost_nano_usd' => 125_000_000,
            'completed_at' => now(),
        ]);

        Generation::query()->whereKey($generation->getKey())->update(['created_at' => $createdAt]);

        return $generation->refresh();
    }
}
