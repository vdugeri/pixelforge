<?php

declare(strict_types=1);

namespace App\Domain\Pixelforge\Data;

use App\Domain\Billing\ValueObjects\NanoUsd;
use Carbon\CarbonImmutable;

final readonly class UsageDay
{
    public function __construct(
        public CarbonImmutable $date,
        public int $generations,
        public int $inputTextTokens,
        public int $inputImageTokens,
        public int $outputTokens,
        public int $reasoningTokens,
        public string $costUsd,
        public NanoUsd $costNanoUsd,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $cost = (string) $data['cost_usd'];

        return new self(
            date: CarbonImmutable::parse((string) $data['date'])->utc()->startOfDay(),
            generations: (int) $data['generations'],
            inputTextTokens: (int) $data['input_text_tokens'],
            inputImageTokens: (int) $data['input_image_tokens'],
            outputTokens: (int) $data['output_tokens'],
            reasoningTokens: (int) $data['reasoning_tokens'],
            costUsd: $cost,
            costNanoUsd: NanoUsd::fromUsdString($cost),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'date' => $this->date->toDateString(),
            'generations' => $this->generations,
            'input_text_tokens' => $this->inputTextTokens,
            'input_image_tokens' => $this->inputImageTokens,
            'output_tokens' => $this->outputTokens,
            'reasoning_tokens' => $this->reasoningTokens,
            'cost_usd' => $this->costUsd,
            'cost_nano_usd' => $this->costNanoUsd->value,
        ];
    }
}
