<?php

declare(strict_types=1);

namespace App\Domain\Pixelforge\Exceptions;

use Throwable;

final class PixelforgeRequestException extends PixelforgeException
{
    /**
     * @param  array<string, mixed>  $details
     */
    public function __construct(
        string $message,
        ?int $httpStatus,
        ?string $providerCode,
        ?int $retryAfterSeconds = null,
        public readonly array $details = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $httpStatus, $providerCode, $retryAfterSeconds, $previous);
    }

    private const RETRYABLE_CODES = [
        'rate_limit_exceeded',
        'concurrency_limit_exceeded',
        'overloaded',
        'not_found',
    ];

    private const TERMINAL_CODES = [
        'invalid_api_key',
        'validation_failed',
        'content_policy_violation',
        'idempotency_key_reused',
        'daily_limit_exceeded',
    ];

    public function countsAsOutage(): bool
    {
        return $this->httpStatus !== null && $this->httpStatus >= 500;
    }

    public function isRetryable(): bool
    {
        if ($this->providerCode !== null && in_array($this->providerCode, self::RETRYABLE_CODES, true)) {
            return true;
        }

        return $this->httpStatus !== null && $this->httpStatus >= 500;
    }

    public function isTerminal(): bool
    {
        return $this->providerCode !== null
            && in_array($this->providerCode, self::TERMINAL_CODES, true);
    }
}
