<?php

declare(strict_types=1);

namespace App\Domain\Pixelforge\Pricing;

use App\Domain\Pixelforge\Data\Pricing;
use App\Domain\Pixelforge\Exceptions\PixelforgeException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

final class PricingService
{
    private const CACHE_KEY = 'pixelforge.pricing.current';

    private const LAST_GOOD_KEY = 'pixelforge.pricing.last_good';

    public function __construct(private readonly PricingClient $client) {}

    public function current(): ?Pricing
    {
        $cached = Cache::get(self::CACHE_KEY);

        if ($cached instanceof Pricing) {
            return $cached;
        }

        try {
            return $this->refresh();
        } catch (PixelforgeException $exception) {
            Log::warning('provider.pricing_unavailable', [
                'event' => 'provider.pricing_unavailable',
                'error_code' => $exception->providerCode,
                'provider_http_status' => $exception->httpStatus,
            ]);

            $lastGood = Cache::get(self::LAST_GOOD_KEY);

            return $lastGood instanceof Pricing ? $lastGood : null;
        }
    }

    public function refresh(): Pricing
    {
        $pricing = $this->client->fetch();
        $ttl = (int) config('pixelforge.pricing_cache_seconds', 300);

        Cache::put(self::CACHE_KEY, $pricing, $ttl);
        Cache::forever(self::LAST_GOOD_KEY, $pricing);

        return $pricing;
    }

    public function lastGood(): ?Pricing
    {
        $cached = Cache::get(self::LAST_GOOD_KEY);

        return $cached instanceof Pricing ? $cached : null;
    }

    public function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
        Cache::forget(self::LAST_GOOD_KEY);
    }
}
