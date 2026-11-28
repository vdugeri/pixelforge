<?php

declare(strict_types=1);

namespace App\Domain\Pixelforge\Data;

use App\Domain\Billing\ValueObjects\NanoUsd;
use InvalidArgumentException;

final readonly class ProviderRates
{
    private const KEYS = [
        'input_text_tokens',
        'input_image_tokens',
        'output_tokens',
        'reasoning_tokens',
    ];

    /**
     * @param  array<string, string>  $rates
     */
    public function __construct(public array $rates) {}

    /**
     * @param  array<string, mixed>  $rates
     */
    public static function fromArray(array $rates): self
    {
        $normalized = [];

        foreach (self::KEYS as $key) {
            if (! array_key_exists($key, $rates)) {
                throw new InvalidArgumentException("Missing Pixelforge rate: {$key}");
            }

            $normalized[$key] = (string) $rates[$key];
        }

        return new self($normalized);
    }

    /**
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return $this->rates;
    }

    public function ratePerTokenNano(string $tokenType): int
    {
        if (! array_key_exists($tokenType, $this->rates)) {
            throw new InvalidArgumentException("Unknown token type: {$tokenType}");
        }

        return NanoUsd::ratePerTokenNanoFromUsdPerMillion($this->rates[$tokenType]);
    }
}
