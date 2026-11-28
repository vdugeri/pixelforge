<?php

namespace Tests\Feature\Generation;

use App\Domain\Generation\Enums\GenerationStatus;
use App\Domain\Generation\Models\Generation;
use App\Domain\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ImageDownloadTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_owner_can_download_a_finished_image_as_an_attachment(): void
    {
        $user = User::factory()->create();
        $generation = $this->generation($user);

        Http::fake(['images.pixelforge.test/*' => Http::response('PNG-BYTES', 200, ['Content-Type' => 'image/png'])]);

        $response = $this->actingAs($user)->get("/generations/{$generation->id}/download");

        $response->assertOk();
        $this->assertSame('PNG-BYTES', $response->getContent());
        $this->assertSame('image/png', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString("{$generation->reference}.png", $response->headers->get('Content-Disposition'));
    }

    #[Test]
    public function other_users_cannot_download_it(): void
    {
        $generation = $this->generation(User::factory()->create());

        Http::fake();

        $this->actingAs(User::factory()->create())
            ->get("/generations/{$generation->id}/download")
            ->assertNotFound();

        Http::assertNothingSent();
    }

    #[Test]
    public function guests_are_redirected_to_login(): void
    {
        $generation = $this->generation(User::factory()->create());

        $this->get("/generations/{$generation->id}/download")->assertRedirect('/login');
    }

    #[Test]
    public function unfinished_generations_have_nothing_to_download(): void
    {
        $user = User::factory()->create();
        $generation = $this->generation($user, [
            'status' => GenerationStatus::Processing,
            'image_url' => null,
            'image_url_expires_at' => null,
        ]);

        $this->actingAs($user)->get("/generations/{$generation->id}/download")->assertNotFound();
    }

    #[Test]
    public function an_expired_image_sends_the_user_back_without_calling_the_provider(): void
    {
        $user = User::factory()->create();
        $generation = $this->generation($user, ['image_url_expires_at' => now()->subMinute()]);

        Http::fake();

        $this->actingAs($user)
            ->get("/generations/{$generation->id}/download")
            ->assertRedirect('/generations');

        Http::assertNothingSent();
    }

    #[Test]
    public function a_provider_failure_sends_the_user_back(): void
    {
        $user = User::factory()->create();
        $generation = $this->generation($user);

        Http::fake(['images.pixelforge.test/*' => Http::response('', 403)]);

        $this->actingAs($user)
            ->get("/generations/{$generation->id}/download")
            ->assertRedirect('/generations');
    }

    #[Test]
    public function non_https_image_urls_are_never_fetched(): void
    {
        $user = User::factory()->create();
        $generation = $this->generation($user, ['image_url' => 'http://169.254.169.254/latest/meta-data']);

        Http::fake();

        $this->actingAs($user)->get("/generations/{$generation->id}/download")->assertNotFound();

        Http::assertNothingSent();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function generation(User $user, array $overrides = []): Generation
    {
        return Generation::query()->create(array_merge([
            'reference' => (string) Str::ulid(),
            'user_id' => $user->id,
            'prompt' => 'A lighthouse',
            'size' => '1024x1024',
            'quality' => 'medium',
            'reference_image_urls' => [],
            'status' => GenerationStatus::Succeeded,
            'image_url' => 'https://images.pixelforge.test/gen_1.png?signature=x',
            'image_url_expires_at' => now()->addHours(5),
            'estimated_provider_cost_nano_usd' => 100,
            'estimated_user_cost_nano_usd' => 125,
        ], $overrides));
    }
}
