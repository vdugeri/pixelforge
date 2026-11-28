<?php

declare(strict_types=1);

namespace App\Domain\Generation\Jobs;

use App\Domain\Generation\Enums\GenerationStatus;
use App\Domain\Generation\Services\GenerationService;
use App\Domain\Pixelforge\Circuit\CircuitBreakerService;
use App\Domain\Pixelforge\Circuit\CircuitOperation;
use App\Domain\Pixelforge\Client\PixelforgeClient;
use App\Domain\Pixelforge\Exceptions\CircuitOpenException;
use App\Domain\Pixelforge\Exceptions\MissingPixelforgeApiKeyException;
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
use Illuminate\Support\Facades\Log;
use Throwable;

final class SubmitGenerationJob implements ShouldBeUnique, ShouldQueue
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
        return (int) config('generation.submit_retry_until_minutes', 45) * 60;
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->addMinutes((int) config('generation.submit_retry_until_minutes', 45));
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

        LogContext::withGeneration($generation->getKey(), $generation->reference);

        if ($generation->status === GenerationStatus::Succeeded
            || $generation->status === GenerationStatus::Failed
            || $generation->provider_generation_id !== null) {
            return;
        }

        if ($circuit->isOpen(CircuitOperation::Create)) {
            Log::info('generation.submit_deferred', [
                'event' => 'generation.submit_deferred',
                'generation_id' => $generation->getKey(),
                'reason' => 'circuit_open',
            ]);

            $this->release(30 + random_int(0, 10));

            return;
        }

        $attempt = $generations->recordSubmitAttempt($generation->getKey());
        $maxAttempts = (int) config('generation.max_submit_attempts', 8);

        if ($attempt > $maxAttempts) {
            $generations->markFailed(
                $generation->getKey(),
                'provider_unavailable',
                'The image provider is unavailable right now. You were not charged; please try again later.',
            );

            return;
        }

        try {
            $provider = $client->createGeneration(
                $generation->input(),
                $generation->reference,
                $generation->reference,
            );

            $generations->applyProviderResult($provider, $generation->reference);

            Log::info('generation.submitted', [
                'event' => 'generation.submitted',
                'generation_id' => $generation->getKey(),
                'reference' => $generation->reference,
                'provider_generation_id' => $provider->id,
                'attempt' => $attempt,
            ]);
        } catch (CircuitOpenException $exception) {
            $this->release($exception->retryDelaySeconds(30));
        } catch (OutboundRateLimitedException $exception) {
            $this->release(max(1, $exception->availableInSeconds) + random_int(0, 5));
        } catch (PixelforgeRequestException $exception) {
            if ($exception->isTerminal()) {
                $generations->markFailed(
                    $generation->getKey(),
                    $exception->providerCode ?? 'provider_rejected',
                    $this->userMessage($exception),
                );

                return;
            }

            if ($attempt >= $maxAttempts) {
                $generations->markFailed(
                    $generation->getKey(),
                    'provider_unavailable',
                    'The image provider could not start this generation. You were not charged; please try again later.',
                );

                return;
            }

            $this->release($this->retryDelay($exception->retryAfterSeconds, $attempt));
        } catch (MissingPixelforgeApiKeyException) {
            $generations->markFailed(
                $generation->getKey(),
                'missing_api_key',
                'Image generation is not configured. You were not charged.',
            );
        } catch (PixelforgeConnectionException) {
            if ($attempt >= $maxAttempts) {
                $generations->markFailed(
                    $generation->getKey(),
                    'provider_unavailable',
                    'The image provider could not be reached. You were not charged; please try again later.',
                );

                return;
            }

            $this->release($this->retryDelay(null, $attempt));
        }
    }

    public function failed(?Throwable $exception): void
    {
        app(GenerationService::class)->markFailed(
            $this->generationId,
            'provider_unavailable',
            'The image provider did not accept this generation in time. You were not charged.',
        );

        Log::error('generation.submit_failed', [
            'event' => 'generation.submit_failed',
            'generation_id' => $this->generationId,
            'exception_class' => $exception?->getMessage() !== null ? $exception::class : null,
        ]);
    }

    private function retryDelay(?int $retryAfterSeconds, int $attempt): int
    {
        $base = min(300, 5 * (2 ** max(0, $attempt - 1)));

        return max($retryAfterSeconds ?? 0, $base) + random_int(0, 5);
    }

    private function userMessage(PixelforgeRequestException $exception): string
    {
        return match ($exception->providerCode) {
            'content_policy_violation' => 'The prompt was rejected by the image provider\'s content policy. You were not charged.',
            'daily_limit_exceeded' => 'The image provider\'s daily generation limit has been reached. Try again tomorrow; you were not charged.',
            'invalid_api_key' => 'Image generation is misconfigured. You were not charged.',
            'validation_failed' => 'The image provider rejected this request. You were not charged.',
            'idempotency_key_reused' => 'This generation could not be submitted safely. You were not charged.',
            default => 'The image provider rejected this generation. You were not charged.',
        };
    }
}
