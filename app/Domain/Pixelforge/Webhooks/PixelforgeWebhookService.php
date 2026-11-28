<?php

declare(strict_types=1);

namespace App\Domain\Pixelforge\Webhooks;

use App\Domain\Pixelforge\Exceptions\InvalidWebhookPayloadException;
use App\Domain\Pixelforge\Exceptions\InvalidWebhookSignatureException;
use App\Domain\Pixelforge\Jobs\ProcessProviderEventJob;
use App\Domain\Pixelforge\Repositories\ProviderEventRepository;
use App\Domain\Pixelforge\Support\SignatureVerifier;
use App\Support\Logging\LogContext;
use Illuminate\Support\Facades\Log;

final class PixelforgeWebhookService
{
    public function __construct(
        private readonly SignatureVerifier $verifier,
        private readonly ProviderEventRepository $events,
    ) {}

    /**
     * Signature-check, deduplicate, persist, and enqueue. The controller only
     * maps the result to a status code so it stays thin.
     *
     * @throws InvalidWebhookSignatureException
     * @throws InvalidWebhookPayloadException
     */
    public function ingest(
        string $rawBody,
        ?string $signatureHeader,
        ?string $eventIdHeader,
        ?string $eventTypeHeader,
        ?int $deliveryAttempt,
    ): WebhookIngestionResult {
        $secret = (string) config('pixelforge.webhook_secret');

        if (! $this->verifier->verify($rawBody, $signatureHeader, $secret)) {
            Log::warning('webhook.signature_rejected', [
                'event' => 'webhook.signature_rejected',
                'reason' => 'invalid_signature',
            ]);

            throw new InvalidWebhookSignatureException;
        }

        $payload = json_decode($rawBody, true);

        if (! is_array($payload)) {
            throw new InvalidWebhookPayloadException('invalid_json');
        }

        $eventId = (string) ($payload['id'] ?? $eventIdHeader ?? '');
        $type = (string) ($payload['type'] ?? $eventTypeHeader ?? '');
        $object = $payload['data']['object'] ?? null;

        if ($eventId === '' || $type === '') {
            throw new InvalidWebhookPayloadException('missing_event_fields');
        }

        if ($type !== 'ping' && ! is_array($object)) {
            throw new InvalidWebhookPayloadException('missing_generation_object');
        }

        $object = is_array($object) ? $object : [];

        $providerGenerationId = isset($object['id']) ? (string) $object['id'] : null;
        $reference = isset($object['metadata']['reference']) ? (string) $object['metadata']['reference'] : null;

        [$event, $created] = $this->events->createIfAbsent([
            'provider_event_id' => $eventId,
            'type' => $type,
            'provider_generation_id' => $providerGenerationId,
            'generation_reference' => $reference,
            'delivery_attempt' => max(1, $deliveryAttempt ?? 1),
            'payload' => $payload,
            'received_at' => now(),
            'attempts' => 0,
        ]);

        LogContext::withProviderEvent($eventId, $reference, $providerGenerationId, $type);

        if (! $created) {
            Log::info('webhook.duplicate', [
                'event' => 'webhook.duplicate',
                'provider_event_id' => $eventId,
                'provider_event_type' => $type,
                'delivery_attempt' => $deliveryAttempt,
            ]);

            return WebhookIngestionResult::Duplicate;
        }

        Log::info('webhook.received', [
            'event' => 'webhook.received',
            'provider_event_id' => $eventId,
            'provider_event_type' => $type,
            'delivery_attempt' => $deliveryAttempt,
            'signature_valid' => true,
        ]);

        ProcessProviderEventJob::dispatch($event->getKey())
            ->onQueue((string) config('pixelforge.queues.webhooks', 'webhooks'));

        return WebhookIngestionResult::Accepted;
    }
}
