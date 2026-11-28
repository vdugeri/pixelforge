<?php

declare(strict_types=1);

namespace App\Domain\Pixelforge\Services;

use App\Domain\Generation\Exceptions\OrphanedGenerationException;
use App\Domain\Generation\Services\GenerationService;
use App\Domain\Pixelforge\Data\ProviderGeneration;
use App\Domain\Pixelforge\Exceptions\InvalidWebhookPayloadException;
use App\Domain\Pixelforge\Models\ProviderEvent;
use App\Domain\Pixelforge\Repositories\ProviderEventRepository;
use App\Support\Logging\LogContext;
use Illuminate\Support\Facades\Log;

final class ProviderEventProcessor
{
    public function __construct(
        private readonly ProviderEventRepository $events,
        private readonly GenerationService $generations,
    ) {}

    /**
     * @throws OrphanedGenerationException
     * @throws InvalidWebhookPayloadException
     */
    public function process(ProviderEvent $event): void
    {
        if ($event->isProcessed()) {
            return;
        }

        LogContext::withProviderEvent(
            $event->provider_event_id,
            $event->generation_reference,
            $event->provider_generation_id,
            $event->type,
        );

        if ($event->type === 'ping') {
            $this->events->markProcessed($event);

            Log::info('webhook.processed', [
                'event' => 'webhook.processed',
                'provider_event_id' => $event->provider_event_id,
                'provider_event_type' => 'ping',
            ]);

            return;
        }

        $object = $event->payload['data']['object'] ?? null;

        if (! is_array($object)) {
            throw new InvalidWebhookPayloadException('missing_generation_object');
        }

        $provider = ProviderGeneration::fromArray($object);
        $reference = $event->generation_reference ?? $provider->reference();

        try {
            $generation = $this->generations->applyProviderResult($provider, $reference);
        } catch (OrphanedGenerationException $exception) {
            $this->events->recordFailure($event, $exception->getMessage());

            Log::warning('webhook.orphaned', [
                'event' => 'webhook.orphaned',
                'provider_event_id' => $event->provider_event_id,
                'provider_generation_id' => $event->provider_generation_id,
                'attempts' => $event->attempts,
            ]);

            throw $exception;
        }

        $this->events->markProcessed($event);

        Log::info('webhook.processed', [
            'event' => 'webhook.processed',
            'provider_event_id' => $event->provider_event_id,
            'provider_event_type' => $event->type,
            'provider_generation_id' => $provider->id,
            'generation_id' => $generation->getKey(),
            'status' => $generation->status->value,
        ]);
    }
}
