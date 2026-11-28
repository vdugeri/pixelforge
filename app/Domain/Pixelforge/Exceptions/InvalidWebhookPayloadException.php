<?php

declare(strict_types=1);

namespace App\Domain\Pixelforge\Exceptions;

final class InvalidWebhookPayloadException extends PixelforgeException
{
    public function __construct(string $reason = 'invalid_payload')
    {
        parent::__construct('Invalid Pixelforge webhook payload.', 400, $reason);
    }
}
