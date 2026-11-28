<?php

declare(strict_types=1);

namespace App\Domain\Pixelforge\Exceptions;

final class MissingPixelforgeApiKeyException extends PixelforgeException
{
    public function __construct()
    {
        parent::__construct('PIXELFORGE_API_KEY is not configured.', null, 'missing_api_key');
    }
}
