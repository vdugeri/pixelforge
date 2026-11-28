<?php

namespace Tests\Feature\Generation;

use App\Domain\Billing\Services\BillingService;
use App\Domain\Billing\ValueObjects\NanoUsd;
use App\Domain\Generation\Enums\GenerationStatus;
use App\Domain\Generation\Jobs\PollGenerationJob;
use App\Domain\Generation\Models\Generation;
use App\Domain\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PixelforgeFixtures;
use Tests\TestCase;

class PollingTest extends TestCase
{
    use PixelforgeFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config(['queue.default' => 'sync']);
    }

    #[Test]
    public function it_polls_the_provider_and_settles_the_generation(): void
    {
        $user = User::factory()->create(['credit_balance_nano_usd' => 1_000_000_000]);
        $generation = $this->makeGeneration($user);

        app(BillingService::class)->holdForGeneration($generation, NanoUsd::fromNano(125_000_000));

        Http::fake([
            'pixelforge.promptedit.dev/v1/generations/gen_test_1' => Http::response($this->succeededGenerationPayload(), 200),
        ]);

        PollGenerationJob::dispatchSync($generation->getKey());

        $generation->refresh();

        $this->assertSame(GenerationStatus::Succeeded, $generation->status);
        $this->assertSame('https://pixelforge.test/images/gen_test_1.png?signature=x', $generation->image_url);
        $this->assertSame(305_510_000, $generation->actual_provider_cost_nano_usd);
        $this->assertSame(381_887_500, $generation->actual_user_cost_nano_usd);
        $this->assertDatabaseCount('ledger_entries', 1);
        $this->assertSame(618_112_500, $user->fresh()->credit_balance_nano_usd);
    }

    #[Test]
    public function it_does_not_poll_a_terminal_generation(): void
    {
        $generation = $this->makeGeneration(
            User::factory()->create(),
            ['status' => GenerationStatus::Succeeded],
        );

        Http::fake();

        PollGenerationJob::dispatchSync($generation->getKey());

        Http::assertNothingSent();
        $this->assertSame(GenerationStatus::Succeeded, $generation->fresh()->status);
    }

    #[Test]
    public function it_returns_quietly_when_the_generation_no_longer_exists(): void
    {
        Http::fake();

        PollGenerationJob::dispatchSync(999_999);

        Http::assertNothingSent();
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
}
