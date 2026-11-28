<?php

namespace Tests\Feature\Generation;

use App\Domain\Billing\Enums\CreditHoldStatus;
use App\Domain\Billing\Models\CreditHold;
use App\Domain\Generation\Enums\GenerationStatus;
use App\Domain\Generation\Models\Generation;
use App\Domain\Generation\Services\GenerationService;
use App\Domain\Identity\Models\User;
use App\Domain\Pixelforge\Data\ProviderGeneration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PixelforgeFixtures;
use Tests\TestCase;

class WatchdogTest extends TestCase
{
    use PixelforgeFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config(['pixelforge.api_key' => 'pf_test_key', 'queue.default' => 'sync']);
    }

    #[Test]
    public function a_stale_generation_the_provider_finished_is_settled_not_failed(): void
    {
        $user = User::factory()->create(['credit_balance_nano_usd' => 1_000_000_000]);
        $generation = $this->staleGeneration($user, minutesOld: 20);

        Http::fake([
            '*/generations/gen_test_1' => Http::response($this->succeededGenerationPayload(), 200),
        ]);

        $this->expire();

        $generation->refresh();

        $this->assertSame(GenerationStatus::Succeeded, $generation->status);
        $this->assertDatabaseCount('ledger_entries', 1);
        $this->assertSame(618_112_500, $user->fresh()->credit_balance_nano_usd);
    }

    #[Test]
    public function a_stale_generation_the_provider_is_still_processing_is_failed_and_unbilled(): void
    {
        $user = User::factory()->create(['credit_balance_nano_usd' => 1_000_000_000]);
        $generation = $this->staleGeneration($user, minutesOld: 20);

        Http::fake([
            '*/generations/gen_test_1' => Http::response($this->generationPayload(['status' => 'processing']), 200),
        ]);

        $this->expire();

        $generation->refresh();

        $this->assertSame(GenerationStatus::Failed, $generation->status);
        $this->assertSame('provider_timeout', $generation->failure_code);
        $this->assertDatabaseCount('ledger_entries', 0);
        $this->assertSame(CreditHoldStatus::Released, CreditHold::query()->firstOrFail()->status);
    }

    #[Test]
    public function an_unverifiable_stale_generation_is_deferred_until_the_hard_timeout(): void
    {
        $user = User::factory()->create(['credit_balance_nano_usd' => 1_000_000_000]);
        $recent = $this->staleGeneration($user, minutesOld: 20);
        $ancient = $this->staleGeneration($user, minutesOld: 90, providerId: 'gen_test_2');

        Http::fake(['*' => Http::response(['error' => ['code' => 'overloaded', 'message' => 'x']], 503)]);

        $this->expire();

        $this->assertSame(GenerationStatus::Queued, $recent->fresh()->status);
        $this->assertSame(GenerationStatus::Failed, $ancient->fresh()->status);
        $this->assertSame('provider_timeout', $ancient->fresh()->failure_code);
    }

    #[Test]
    public function a_stale_generation_without_a_provider_id_is_failed_without_calling_the_provider(): void
    {
        $user = User::factory()->create(['credit_balance_nano_usd' => 1_000_000_000]);
        $generation = $this->staleGeneration($user, minutesOld: 20, providerId: null);

        Http::fake();

        $this->expire();

        Http::assertNothingSent();
        $this->assertSame(GenerationStatus::Failed, $generation->fresh()->status);
    }

    #[Test]
    public function a_late_success_after_a_watchdog_timeout_is_recovered_and_charged_once(): void
    {
        $user = User::factory()->create(['credit_balance_nano_usd' => 1_000_000_000]);
        $generation = $this->staleGeneration($user, minutesOld: 20);

        Http::fake([
            '*/generations/gen_test_1' => Http::response($this->generationPayload(['status' => 'processing']), 200),
        ]);
        $this->expire();
        $this->assertSame(GenerationStatus::Failed, $generation->fresh()->status);

        $service = app(GenerationService::class);
        $late = ProviderGeneration::fromArray($this->succeededGenerationPayload());

        $service->applyProviderResult($late, $generation->reference);
        $service->applyProviderResult($late, $generation->reference);

        $generation->refresh();

        $this->assertSame(GenerationStatus::Succeeded, $generation->status);
        $this->assertNull($generation->failure_code);
        $this->assertSame(381_887_500, $generation->actual_user_cost_nano_usd);
        $this->assertDatabaseCount('ledger_entries', 1);
        $this->assertSame(618_112_500, $user->fresh()->credit_balance_nano_usd);
    }

    private function expire(): int
    {
        return app(GenerationService::class)->expireStale(now()->subMinutes(15));
    }

    private function staleGeneration(User $user, int $minutesOld, ?string $providerId = 'gen_test_1'): Generation
    {
        $generation = Generation::query()->create([
            'reference' => (string) Str::ulid(),
            'user_id' => $user->id,
            'prompt' => 'A test prompt [succeed]',
            'size' => '1024x1024',
            'quality' => 'medium',
            'reference_image_urls' => [],
            'status' => GenerationStatus::Queued,
            'provider_generation_id' => $providerId,
            'provider_rates' => $this->pricingPayload()['rates'],
            'estimated_provider_cost_nano_usd' => 100_000_000,
            'estimated_user_cost_nano_usd' => 125_000_000,
        ]);

        CreditHold::query()->create([
            'user_id' => $user->id,
            'generation_id' => $generation->id,
            'amount_nano_usd' => 125_000_000,
            'status' => CreditHoldStatus::Active,
        ]);

        $generation->forceFill(['created_at' => now()->subMinutes($minutesOld)])->saveQuietly();

        return $generation;
    }
}
