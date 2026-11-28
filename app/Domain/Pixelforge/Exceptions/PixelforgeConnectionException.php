<?php

declare(strict_types=1);

namespace App\Domain\Pixelforge\Exceptions;

use Throwable;

final class PixelforgeConnectionException extends PixelforgeException
{
    public function __construct(string $message, ?Throwable $previous = null)
    {
        parent::__construct($message, null, null, null, $previous);
    }

    public function countsAsOutage(): bool
    {
        return true;
    }

    public function isRetryable(): bool
    {
        return true;
    }

    public function isTerminal(): bool
    {
        return false;
    }
}
