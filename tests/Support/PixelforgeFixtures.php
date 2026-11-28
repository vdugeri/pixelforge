<?php

namespace Tests\Support;

trait PixelforgeFixtures
{
    /**
     * @return array<string, mixed>
     */
    protected function pricingPayload(): array
    {
        return [
            'object' => 'pricing',
            'currency' => 'usd',
            'unit' => 'per_1m_tokens',
            'rates' => [
                'input_text_tokens' => '5.00',
                'input_image_tokens' => '10.00',
                'output_tokens' => '40.00',
                'reasoning_tokens' => '12.50',
            ],
            'tokens' => [
                'characters_per_text_token' => 4,
                'text_token_variance' => 0.15,
                'per_reference_image' => 765,
                'output' => [
                    'low' => ['1024x1024' => 280, '1536x1024' => 420, '1024x1536' => 420],
                    'medium' => ['1024x1024' => 1100, '1536x1024' => 1650, '1024x1536' => 1650],
                    'high' => ['1024x1024' => 4300, '1536x1024' => 6450, '1024x1536' => 6450],
                ],
                'reasoning' => [
                    'low' => ['min' => 0, 'max' => 500],
                    'medium' => ['min' => 200, 'max' => 2000],
                    'high' => ['min' => 1000, 'max' => 8000],
                ],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function generationPayload(array $overrides = []): array
    {
        return array_merge([
            'id' => 'gen_test_1',
            'object' => 'generation',
            'status' => 'queued',
            'prompt' => 'A test image [succeed]',
            'size' => '1024x1024',
            'quality' => 'medium',
            'reference_images' => [],
            'metadata' => [],
            'image_url' => null,
            'image_url_expires_at' => null,
            'usage' => null,
            'rates' => [
                'input_text_tokens' => '5.00',
                'input_image_tokens' => '10.00',
                'output_tokens' => '40.00',
                'reasoning_tokens' => '12.50',
            ],
            'error' => null,
            'created_at' => '2026-11-28T10:00:00Z',
            'started_at' => null,
            'completed_at' => null,
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function succeededGenerationPayload(array $overrides = []): array
    {
        return $this->generationPayload(array_merge([
            'status' => 'succeeded',
            'usage' => [
                'input_text_tokens' => 12,
                'input_image_tokens' => 765,
                'output_tokens' => 6450,
                'reasoning_tokens' => 3184,
                'total_tokens' => 10411,
            ],
            'image_url' => 'https://pixelforge.test/images/gen_test_1.png?signature=x',
            'image_url_expires_at' => '2026-11-29T10:00:20Z',
            'started_at' => '2026-11-28T10:00:01Z',
            'completed_at' => '2026-11-28T10:00:20Z',
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function failedGenerationPayload(array $overrides = []): array
    {
        return $this->generationPayload(array_merge([
            'status' => 'failed',
            'error' => [
                'code' => 'generation_failed',
                'message' => 'The model could not produce an image.',
            ],
            'started_at' => '2026-11-28T10:00:01Z',
            'completed_at' => '2026-11-28T10:00:20Z',
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $generation
     * @return array<string, mixed>
     */
    protected function webhookEvent(string $type, array $generation, string $eventId = 'evt_test_1'): array
    {
        return [
            'id' => $eventId,
            'object' => 'event',
            'type' => $type,
            'created_at' => '2026-11-28T10:00:00Z',
            'data' => ['object' => $generation],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{body: string, headers: array<string, string>}
     */
    protected function signedWebhook(array $payload, ?int $timestamp = null, ?string $eventId = null): array
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $timestamp ??= time();
        $secret = (string) config('pixelforge.webhook_secret');
        $signature = hash_hmac('sha256', "{$timestamp}.{$body}", $secret);

        return [
            'body' => $body,
            'headers' => [
                'CONTENT_TYPE' => 'application/json',
                'Pixelforge-Event-Id' => $eventId ?? (string) $payload['id'],
                'Pixelforge-Event-Type' => (string) $payload['type'],
                'Pixelforge-Delivery-Attempt' => '1',
                'Pixelforge-Signature' => "t={$timestamp},v1={$signature}",
            ],
        ];
    }
}
