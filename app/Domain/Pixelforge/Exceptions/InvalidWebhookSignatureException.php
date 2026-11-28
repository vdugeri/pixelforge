<?php

declare(strict_types=1);

namespace App\Domain\Pixelforge\Exceptions;

final class InvalidWebhookSignatureException extends PixelforgeException
{
    public function __construct(string $reason = 'invalid_signature')
    {
        parent::__construct('Invalid Pixelforge webhook signature.', 400, $reason);
    }
}
