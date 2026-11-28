<?php

declare(strict_types=1);

namespace App\Domain\Pixelforge\Support;

/**
 * Stable, non-reversible identifier for the configured API key. Used to scope
 * reconciliation to the key that is actually in use and to detect when the key
 * has been rotated, without ever storing or logging the key itself.
 */
final class KeyFingerprint
{
    public static function current(): ?string
    {
        return self::of(config('pixelforge.api_key'));
    }

    public static function of(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : substr(hash('sha256', $value), 0, 12);
    }
}
