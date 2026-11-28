<?php

declare(strict_types=1);

namespace App\Domain\Pixelforge\Exceptions;

final class PricingUnavailableException extends PixelforgeException
{
    public function __construct()
    {
        parent::__construct('Pricing is temporarily unavailable.', null, 'pricing_unavailable');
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
