<?php

declare(strict_types=1);

namespace App\Domain\Pixelforge\Jobs;

use App\Domain\Generation\Exceptions\OrphanedGenerationException;
use App\Domain\Pixelforge\Exceptions\InvalidWebhookPayloadException;
use App\Domain\Pixelforge\Repositories\ProviderEventRepository;
use App\Domain\Pixelforge\Services\ProviderEventProcessor;
use App\Support\Logging\LogContext;
use DateTimeInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

final class ProcessProviderEventJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 0;

    public int $maxExceptions = 10;

    public function __construct(public readonly int $providerEventId)
    {
        $this->onQueue((string) config('pixelforge.queues.webhooks', 'webhooks'));
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->addMinutes(15);
    }

    public function handle(
        ProviderEventProcessor $processor,
        ProviderEventRepository $events,
    ): void {
        $event = $events->find($this->providerEventId);

        if ($event === null || $event->isProcessed()) {
            return;
        }

        LogContext::withProviderEvent(
            $event->provider_event_id,
            $event->generation_reference,
            $event->provider_generation_id,
            $event->type,
        );

        try {
            $processor->process($event);
        } catch (OrphanedGenerationException $exception) {
            if ($this->attempts() >= (int) config('pixelforge.webhook_max_attempts', 8)) {
                Log::warning('webhook.orphaned', [
                    'event' => 'webhook.orphaned',
                    'provider_event_id' => $event->provider_event_id,
                    'attempts' => $event->attempts,
                    'outcome' => 'abandoned_for_scheduler',
                ]);

                return;
            }

            $this->release($this->backoffSeconds($this->attempts()));
        } catch (InvalidWebhookPayloadException $exception) {
            $events->recordFailure($event, $exception->getMessage());
            $events->markProcessed($event);

            Log::warning('webhook.rejected', [
                'event' => 'webhook.rejected',
                'provider_event_id' => $event->provider_event_id,
                'reason' => $exception->providerCode,
            ]);
        } catch (Throwable $exception) {
            $events->recordFailure($event, $exception->getMessage());

            throw $exception;
        }
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('webhook.failed', [
            'event' => 'webhook.failed',
            'provider_event_id' => $this->providerEventId,
            'exception_class' => $exception === null ? null : $exception::class,
        ]);
    }

    private function backoffSeconds(int $attempt): int
    {
        return min(300, 5 * (2 ** max(0, $attempt - 1))) + random_int(0, 5);
    }
}
