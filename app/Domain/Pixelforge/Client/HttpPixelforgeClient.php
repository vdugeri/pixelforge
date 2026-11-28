<?php

declare(strict_types=1);

namespace App\Domain\Pixelforge\Client;

use App\Domain\Generation\Data\GenerationInput;
use App\Domain\Pixelforge\Circuit\CircuitBreakerService;
use App\Domain\Pixelforge\Circuit\CircuitOperation;
use App\Domain\Pixelforge\Data\ProviderGeneration;
use App\Domain\Pixelforge\Data\UsageReport;
use App\Domain\Pixelforge\Exceptions\MissingPixelforgeApiKeyException;
use App\Domain\Pixelforge\Exceptions\OutboundRateLimitedException;
use App\Domain\Pixelforge\Exceptions\PixelforgeConnectionException;
use App\Domain\Pixelforge\Exceptions\PixelforgeRequestException;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

final class HttpPixelforgeClient implements PixelforgeClient
{
    public function __construct(
        private readonly CircuitBreakerService $circuit,
        private readonly ProviderRateLimiter $limiter,
    ) {}

    public function createGeneration(
        GenerationInput $input,
        string $idempotencyKey,
        string $reference,
    ): ProviderGeneration {
        $data = $this->call(
            CircuitOperation::Create,
            'POST',
            '/generations',
            $input->providerPayload($reference),
            ['Idempotency-Key' => $idempotencyKey],
        );

        return ProviderGeneration::fromArray($data);
    }

    public function getGeneration(string $providerGenerationId): ProviderGeneration
    {
        $data = $this->call(
            CircuitOperation::Read,
            'GET',
            '/generations/'.rawurlencode($providerGenerationId),
        );

        return ProviderGeneration::fromArray($data);
    }

    public function usage(CarbonImmutable $start, CarbonImmutable $end): UsageReport
    {
        $data = $this->call(
            CircuitOperation::Usage,
            'GET',
            '/usage',
            [
                'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(),
            ],
        );

        return UsageReport::fromArray($data);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $headers
     * @return array<string, mixed>
     */
    private function call(
        CircuitOperation $operation,
        string $method,
        string $path,
        array $payload = [],
        array $headers = [],
    ): array {
        $apiKey = (string) config('pixelforge.api_key');

        if ($apiKey === '') {
            throw new MissingPixelforgeApiKeyException;
        }

        $permit = $this->circuit->acquire($operation);
        $startedAt = microtime(true);

        try {
            $this->limiter->acquire();

            $request = Http::acceptJson()
                ->asJson()
                ->withToken($apiKey)
                ->withHeaders($headers)
                ->connectTimeout((int) config('pixelforge.timeouts.connect', 5))
                ->timeout((int) config('pixelforge.timeouts.total', 15));

            $url = rtrim((string) config('pixelforge.base_url'), '/').$path;
            $response = $method === 'GET'
                ? $request->get($url, $payload)
                : $request->{$method}($url, $payload);

            $duration = (int) round((microtime(true) - $startedAt) * 1000);

            $this->logRequest($operation, $method, $path, $response, $duration);

            if ($response->failed()) {
                $error = $response->json('error');
                $error = is_array($error) ? $error : [];

                $exception = new PixelforgeRequestException(
                    message: (string) ($error['message'] ?? 'Pixelforge request failed.'),
                    httpStatus: $response->status(),
                    providerCode: isset($error['code']) ? (string) $error['code'] : null,
                    retryAfterSeconds: $this->intOrNull($response->header('Retry-After')),
                    details: $error,
                );

                $this->circuit->recordOutcome($permit, $exception->countsAsOutage(), $exception->providerCode);

                Log::warning('provider.error', [
                    'event' => 'provider.error',
                    'provider_operation' => $operation->value,
                    'provider_http_status' => $response->status(),
                    'provider_error_code' => $exception->providerCode,
                    'retry_after_seconds' => $exception->retryAfterSeconds,
                ]);

                throw $exception;
            }

            $data = $response->json();

            if (! is_array($data)) {
                $this->circuit->recordOutcome($permit, true, 'invalid_response');

                throw new PixelforgeConnectionException('Pixelforge returned an unparseable response.');
            }

            $this->circuit->recordOutcome($permit, false);

            return $data;
        } catch (OutboundRateLimitedException|PixelforgeRequestException $exception) {
            throw $exception;
        } catch (ConnectionException $exception) {
            $this->circuit->recordOutcome($permit, true, 'connection_error');

            Log::error('provider.error', [
                'event' => 'provider.error',
                'provider_operation' => $operation->value,
                'error_code' => 'connection_error',
            ]);

            throw new PixelforgeConnectionException('Could not connect to Pixelforge.', $exception);
        } catch (Throwable $exception) {
            $this->circuit->recordOutcome($permit, true, 'unexpected_error');

            throw $exception;
        }
    }

    private function logRequest(
        CircuitOperation $operation,
        string $method,
        string $path,
        Response $response,
        int $duration,
    ): void {
        $fields = [
            'event' => 'provider.request',
            'provider_operation' => $operation->value,
            'provider_method' => $method,
            'provider_path' => '/v1'.$path,
            'provider_http_status' => $response->status(),
            'duration_ms' => $duration,
            'retry_after_seconds' => $this->intOrNull($response->header('Retry-After')),
            'rate_limit_remaining' => $this->intOrNull($response->header('X-RateLimit-Remaining')),
        ];

        if ($response->failed()) {
            Log::warning('provider.request', $fields);

            return;
        }

        Log::info('provider.request', $fields);
    }

    private function intOrNull(?string $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }
}
