<?php

declare(strict_types=1);

namespace App\Domain\Pixelforge\Support;

final class SignatureVerifier
{
    public function verify(string $rawBody, ?string $signatureHeader, ?string $secret, ?int $now = null): bool
    {
        if ($secret === null || $secret === '' || $signatureHeader === null || $signatureHeader === '') {
            return false;
        }

        $parts = $this->parse($signatureHeader);
        $timestamp = $parts['t'] ?? null;
        $signature = $parts['v1'] ?? null;

        if ($timestamp === null || $signature === null || ! ctype_digit((string) $timestamp)) {
            return false;
        }

        $timestamp = (int) $timestamp;
        $tolerance = (int) config('pixelforge.webhook_tolerance_seconds', 300);
        $now ??= time();

        if (abs($now - $timestamp) > $tolerance) {
            return false;
        }

        $expected = hash_hmac('sha256', "{$timestamp}.{$rawBody}", $secret);

        return hash_equals($expected, strtolower((string) $signature));
    }

    /**
     * @return array<string, string>
     */
    public function parse(string $header): array
    {
        $parts = [];

        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');

            if ($key !== '') {
                $parts[$key] = $value;
            }
        }

        return $parts;
    }

    public function sign(string $rawBody, int $timestamp, string $secret): string
    {
        return hash_hmac('sha256', "{$timestamp}.{$rawBody}", $secret);
    }
}
