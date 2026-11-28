<?php

declare(strict_types=1);

namespace App\Support\Logging;

use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

final class RedactSensitiveDataProcessor implements ProcessorInterface
{
    private const REDACTED = '[REDACTED]';

    private const MAX_STRING_LENGTH = 500;

    /**
     * Exact keys only, so fields such as prompt_length or image_url_expires_at
     * remain available for diagnostics.
     */
    private const SENSITIVE_KEYS = [
        'authorization',
        'api_key',
        'apikey',
        'access_token',
        'refresh_token',
        'token',
        'secret',
        'webhook_secret',
        'signature',
        'cookie',
        'password',
        'password_confirmation',
        'prompt',
        'reference_images',
        'reference_image_urls',
        'image_url',
        'payload',
        'body',
        'raw_body',
        'request_body',
        'response_body',
    ];

    public function __invoke(LogRecord $record): LogRecord
    {
        return $record->with(
            context: $this->redact($record->context),
            extra: $this->redact($record->extra),
        );
    }

    private function redact(mixed $value): mixed
    {
        if (is_string($value)) {
            return mb_strlen($value) > self::MAX_STRING_LENGTH
                ? mb_substr($value, 0, self::MAX_STRING_LENGTH).'…'
                : $value;
        }

        if (! is_array($value)) {
            return $value;
        }

        $redacted = [];

        foreach ($value as $key => $item) {
            if (is_string($key) && in_array(strtolower($key), self::SENSITIVE_KEYS, true)) {
                $redacted[$key] = self::REDACTED;

                continue;
            }

            $redacted[$key] = $this->redact($item);
        }

        return $redacted;
    }
}
