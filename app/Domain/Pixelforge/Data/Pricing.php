<?php

declare(strict_types=1);

namespace App\Domain\Pixelforge\Data;

use App\Domain\Billing\ValueObjects\NanoUsd;
use InvalidArgumentException;

final readonly class Pricing
{
    /**
     * @param  array<string, string>  $rates
     * @param  array<string, array<string, int>>  $outputTokens
     * @param  array<string, array{min: int, max: int}>  $reasoningTokens
     */
    public function __construct(
        public array $rates,
        public int $charactersPerTextToken,
        public int $textVariancePercent,
        public int $perReferenceImageTokens,
        public array $outputTokens,
        public array $reasoningTokens,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $tokens = (array) $data['tokens'];

        $output = [];

        foreach ((array) $tokens['output'] as $quality => $sizes) {
            foreach ((array) $sizes as $size => $count) {
                $output[(string) $quality][(string) $size] = (int) $count;
            }
        }

        $reasoning = [];

        foreach ((array) $tokens['reasoning'] as $quality => $range) {
            $reasoning[(string) $quality] = [
                'min' => (int) $range['min'],
                'max' => (int) $range['max'],
            ];
        }

        return new self(
            rates: array_map('strval', (array) $data['rates']),
            charactersPerTextToken: max(1, (int) $tokens['characters_per_text_token']),
            textVariancePercent: (int) round(((float) $tokens['text_token_variance']) * 100),
            perReferenceImageTokens: (int) $tokens['per_reference_image'],
            outputTokens: $output,
            reasoningTokens: $reasoning,
        );
    }

    public function ratePerTokenNano(string $tokenType): int
    {
        if (! isset($this->rates[$tokenType])) {
            throw new InvalidArgumentException("Unknown token type: {$tokenType}");
        }

        return NanoUsd::ratePerTokenNanoFromUsdPerMillion($this->rates[$tokenType]);
    }

    public function outputTokens(string $quality, string $size): int
    {
        return $this->outputTokens[$quality][$size]
            ?? throw new InvalidArgumentException("No output token count for {$quality} {$size}.");
    }

    public function reasoningMax(string $quality): int
    {
        return $this->reasoningTokens[$quality]['max']
            ?? throw new InvalidArgumentException("No reasoning token range for {$quality}.");
    }

    public function reasoningMin(string $quality): int
    {
        return $this->reasoningTokens[$quality]['min']
            ?? throw new InvalidArgumentException("No reasoning token range for {$quality}.");
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'rates' => $this->rates,
            'characters_per_text_token' => $this->charactersPerTextToken,
            'text_variance_percent' => $this->textVariancePercent,
            'per_reference_image_tokens' => $this->perReferenceImageTokens,
            'output_tokens' => $this->outputTokens,
            'reasoning_tokens' => $this->reasoningTokens,
        ];
    }
}
