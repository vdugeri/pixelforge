<?php

declare(strict_types=1);

namespace App\Domain\Generation\Jobs;

use App\Domain\Generation\Enums\GenerationStatus;
use App\Domain\Generation\Services\GenerationService;
use App\Domain\Pixelforge\Circuit\CircuitBreakerService;
use App\Domain\Pixelforge\Circuit\CircuitOperation;
use App\Domain\Pixelforge\Client\PixelforgeClient;
use App\Domain\Pixelforge\Exceptions\CircuitOpenException;
use App\Domain\Pixelforge\Exceptions\OutboundRateLimitedException;
use App\Domain\Pixelforge\Exceptions\PixelforgeConnectionException;
use App\Domain\Pixelforge\Exceptions\PixelforgeRequestException;
use App\Support\Logging\LogContext;
use DateTimeInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

final class PollGenerationJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 0;

    public int $maxExceptions = 10;

    public function __construct(public readonly int $generationId)
    {
        $this->onQueue((string) config('pixelforge.queues.default', 'default'));
    }

    /**
     * One live job per generation. The scheduler re-dispatches every minute;
     * without this, a job that keeps release()-ing during an outage is joined
     * by a new copy each tick, and they all fire at once on recovery.
     */
    public function uniqueId(): string
    {
        return (string) $this->generationId;
    }

    /**
     * The lock outlives released retries, so cap it at the job's retry window.
     */
    public function uniqueFor(): int
    {
        return (int) config('generation.poll_retry_until_minutes', 20) * 60;
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->addMinutes((int) config('generation.poll_retry_until_minutes', 20));
    }

    public function handle(
        GenerationService $generations,
        PixelforgeClient $client,
        CircuitBreakerService $circuit,
    ): void {
        $generation = $generations->find($this->generationId);

        if ($generation === null) {
            return;
        }

        LogContext::withGeneration($generation->getKey(), $generation->reference, $generation->provider_generation_id);

        if ($generation->status !== GenerationStatus::Queued
            && $generation->status !== GenerationStatus::Processing) {
            return;
        }

        if ($generation->provider_generation_id === null) {
            return;
        }

        if ($circuit->isOpen(CircuitOperation::Read)) {
            $this->release(30 + random_int(0, 10));

            return;
        }

        try {
            $provider = $client->getGeneration($generation->provider_generation_id);

            $generations->applyProviderResult($provider, $generation->reference);
        } catch (CircuitOpenException $exception) {
            $this->release($exception->retryDelaySeconds(30));
        } catch (OutboundRateLimitedException $exception) {
            $this->release(max(1, $exception->availableInSeconds) + random_int(0, 5));
        } catch (PixelforgeRequestException $exception) {
            if ($exception->providerCode === 'not_found' && $this->attempts() >= (int) config('generation.max_poll_attempts', 8)) {
                $generations->markFailed(
                    $generation->getKey(),
                    'generation_not_found',
                    'The image provider lost track of this generation. You were not charged.',
                );

                return;
            }

            $this->release($this->retryDelay($exception->retryAfterSeconds));
        } catch (PixelforgeConnectionException) {
            $this->release($this->retryDelay(null));
        }
    }

    private function retryDelay(?int $retryAfterSeconds): int
    {
        $base = min(120, 10 * (2 ** max(0, $this->attempts() - 1)));

        return max($retryAfterSeconds ?? 0, $base) + random_int(0, 5);
    }
}
