<?php

declare(strict_types=1);

namespace App\Domain\Pixelforge\Exceptions;

use RuntimeException;
use Throwable;

class PixelforgeException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?int $httpStatus = null,
        public readonly ?string $providerCode = null,
        public readonly ?int $retryAfterSeconds = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public function countsAsOutage(): bool
    {
        return false;
    }

    public function isRetryable(): bool
    {
        return false;
    }

    public function isTerminal(): bool
    {
        return true;
    }
}
