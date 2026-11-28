<?php

declare(strict_types=1);

namespace App\Domain\Pixelforge\Exceptions;

final class OutboundRateLimitedException extends PixelforgeException
{
    public function __construct(public readonly int $availableInSeconds)
    {
        parent::__construct('Local Pixelforge request budget exhausted.', null, 'outbound_rate_limited');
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
