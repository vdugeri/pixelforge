<?php

declare(strict_types=1);

namespace App\Domain\Pixelforge\Client;

use App\Domain\Pixelforge\Exceptions\OutboundRateLimitedException;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Cache-backed budget shared by every outbound Pixelforge call. The provider
 * allows 60 requests/minute per account; we stay slightly under that so
 * polling and usage sync always have room.
 */
final class ProviderRateLimiter
{
    private const KEY = 'pixelforge:outbound-requests';

    public function __construct(
        private readonly int $perMinute = 55,
    ) {}

    public static function fromConfig(): self
    {
        return new self((int) config('pixelforge.requests_per_minute', 55));
    }

    /**
     * @throws OutboundRateLimitedException
     */
    public function acquire(int $cost = 1): void
    {
        if (RateLimiter::tooManyAttempts(self::KEY, $this->perMinute)) {
            throw new OutboundRateLimitedException(RateLimiter::availableIn(self::KEY));
        }

        for ($i = 0; $i < $cost; $i++) {
            RateLimiter::hit(self::KEY, 60);
        }
    }

    public function remaining(): int
    {
        return RateLimiter::remaining(self::KEY, $this->perMinute);
    }

    public function reset(): void
    {
        RateLimiter::clear(self::KEY);
    }
}
