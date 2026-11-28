<?php

namespace Database\Seeders;

use App\Domain\Generation\Enums\GenerationStatus;
use App\Domain\Generation\Models\Generation;
use App\Domain\Identity\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Local-only sample gallery for the demo user, so the Studio can be judged
 * without spending provider credit. Run explicitly:
 *
 *   php artisan db:seed --class=StudioDemoSeeder
 *
 * It only creates finished generations (succeeded, failed, expired): fake
 * in-flight rows would be picked up by the scheduler and polled or resubmitted
 * against the real provider. Re-running replaces the previous demo rows.
 * Not part of DatabaseSeeder, so it never runs on deploy.
 */
class StudioDemoSeeder extends Seeder
{
    private const ID_PREFIX = 'demo_';

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('The Studio demo data is for local development only.');
        }

        $user = User::query()->where('email', (string) env('SEED_USER_EMAIL', 'demo@example.com'))->first();

        if ($user === null) {
            throw new RuntimeException('Seed the demo user first: php artisan db:seed');
        }

        Generation::query()
            ->where('user_id', $user->getKey())
            ->where('provider_generation_id', 'like', self::ID_PREFIX.'%')
            ->delete();

        $rates = [
            'input_text_tokens' => '5.00',
            'input_image_tokens' => '10.00',
            'output_tokens' => '40.00',
            'reasoning_tokens' => '12.50',
        ];

        $samples = [
            ['A lighthouse on a cliff at dawn, oil painting', '1024x1536', 'high', 'succeeded', 5 * 60 + 12, 38],
            ['Isometric cutaway of a tiny ramen shop, soft studio light', '1536x1024', 'medium', 'succeeded', 90, 22],
            ['Macro photo of a dew-covered spiderweb, shallow depth of field', '1024x1024', 'low', 'succeeded', 15 * 60, 11],
            ['A paper-craft fox leaping over a frozen river', '1536x1024', 'high', 'succeeded', 20 * 60, 5],
            ['Neon-lit rainy alley, cinematic, 35mm film grain', '1024x1536', 'medium', 'succeeded', -30, 49],
            ['Photorealistic portrait of a rodeo clown reading the news', '1024x1024', 'medium', 'failed', 0, 3],
        ];

        foreach ($samples as $index => [$prompt, $size, $quality, $status, $expiresInMinutes, $minutesAgo]) {
            $succeeded = $status === 'succeeded';
            [$w, $h] = array_map('intval', explode('x', $size));

            Generation::query()->create([
                'reference' => (string) Str::ulid(),
                'user_id' => $user->getKey(),
                'prompt' => $prompt,
                'size' => $size,
                'quality' => $quality,
                'reference_image_urls' => [],
                'status' => $succeeded ? GenerationStatus::Succeeded : GenerationStatus::Failed,
                'provider_generation_id' => self::ID_PREFIX.($index + 1),
                'provider_rates' => $rates,
                'submit_attempts' => 1,
                'estimated_provider_cost_nano_usd' => 373_875_000,
                'estimated_user_cost_nano_usd' => 467_343_750,
                'actual_provider_cost_nano_usd' => $succeeded ? 305_510_000 : 0,
                'actual_user_cost_nano_usd' => $succeeded ? 381_887_500 : 0,
                'input_text_tokens' => $succeeded ? 12 : null,
                'input_image_tokens' => $succeeded ? 0 : null,
                'output_tokens' => $succeeded ? 6450 : null,
                'reasoning_tokens' => $succeeded ? 3184 : null,
                'total_tokens' => $succeeded ? 9646 : null,
                'image_url' => $succeeded ? "https://picsum.photos/seed/studio{$index}/{$w}/{$h}" : null,
                'image_url_expires_at' => $succeeded ? now()->addMinutes($expiresInMinutes) : null,
                'failure_code' => $succeeded ? null : 'content_policy_violation',
                'failure_message' => $succeeded ? null : 'The prompt was rejected by the image provider\'s content policy. You were not charged.',
                'submitted_at' => now()->subMinutes($minutesAgo),
                'completed_at' => now()->subMinutes($minutesAgo)->addSeconds(20),
                'created_at' => now()->subMinutes($minutesAgo),
                'updated_at' => now()->subMinutes($minutesAgo),
            ]);
        }
    }
}
