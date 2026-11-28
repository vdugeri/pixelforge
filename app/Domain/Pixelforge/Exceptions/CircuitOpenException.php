<?php

declare(strict_types=1);

namespace App\Domain\Pixelforge\Exceptions;

use Carbon\CarbonImmutable;

final class CircuitOpenException extends PixelforgeException
{
    public function __construct(
        public readonly string $circuitName,
        public readonly ?CarbonImmutable $openUntil = null,
    ) {
        parent::__construct("Circuit breaker [{$circuitName}] is open.", null, 'circuit_open');
    }

    public function isRetryable(): bool
    {
        return true;
    }

    public function isTerminal(): bool
    {
        return false;
    }

    public function retryDelaySeconds(int $fallback = 30): int
    {
        if ($this->openUntil === null) {
            return $fallback;
        }

        return max(1, (int) now()->diffInSeconds($this->openUntil, false));
    }
}
