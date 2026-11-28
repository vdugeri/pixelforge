<?php

declare(strict_types=1);

namespace App\Domain\Pixelforge\Pricing;

use App\Domain\Pixelforge\Circuit\CircuitBreakerService;
use App\Domain\Pixelforge\Circuit\CircuitOperation;
use App\Domain\Pixelforge\Client\ProviderRateLimiter;
use App\Domain\Pixelforge\Data\Pricing;
use App\Domain\Pixelforge\Exceptions\PixelforgeConnectionException;
use App\Domain\Pixelforge\Exceptions\PixelforgeException;
use App\Domain\Pixelforge\Exceptions\PixelforgeRequestException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

final class HttpPricingClient implements PricingClient
{
    public function __construct(
        private readonly CircuitBreakerService $circuit,
        private readonly ProviderRateLimiter $limiter,
    ) {}

    public function fetch(): Pricing
    {
        $permit = $this->circuit->acquire(CircuitOperation::Pricing);
        $this->limiter->acquire();

        $url = rtrim((string) config('pixelforge.base_url'), '/').'/pricing';
        $startedAt = microtime(true);

        try {
            $response = Http::acceptJson()
                ->connectTimeout((int) config('pixelforge.timeouts.connect', 5))
                ->timeout((int) config('pixelforge.timeouts.total', 15))
                ->get($url);

            $status = $response->status();
            $duration = (int) round((microtime(true) - $startedAt) * 1000);

            Log::info('provider.request', [
                'event' => 'provider.request',
                'provider_operation' => CircuitOperation::Pricing->value,
                'provider_method' => 'GET',
                'provider_path' => '/v1/pricing',
                'provider_http_status' => $status,
                'duration_ms' => $duration,
                'rate_limit_remaining' => $this->rateLimitRemaining($response->header('X-RateLimit-Remaining')),
            ]);

            if ($response->failed()) {
                $exception = new PixelforgeRequestException(
                    message: 'Pricing request failed.',
                    httpStatus: $status,
                    providerCode: $response->json('error.code'),
                    retryAfterSeconds: $this->intOrNull($response->header('Retry-After')),
                );

                $this->circuit->recordOutcome($permit, $exception->countsAsOutage(), $exception->providerCode);

                throw $exception;
            }

            $data = $response->json();

            if (! is_array($data)) {
                $this->circuit->recordOutcome($permit, true, 'invalid_response');

                throw new PixelforgeException('Pricing response was not a JSON object.', $status, 'invalid_response');
            }

            $this->circuit->recordOutcome($permit, false);

            return Pricing::fromArray($data);
        } catch (PixelforgeException|ConnectionException $exception) {
            if ($exception instanceof ConnectionException) {
                $this->circuit->recordOutcome($permit, true, 'connection_error');

                throw new PixelforgeConnectionException('Pricing request failed to connect.', $exception);
            }

            throw $exception;
        } catch (Throwable $exception) {
            $this->circuit->recordOutcome($permit, true, 'unexpected_error');

            throw $exception;
        }
    }

    private function rateLimitRemaining(?string $value): ?int
    {
        return $this->intOrNull($value);
    }

    private function intOrNull(?string $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }
}
