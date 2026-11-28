<?php

declare(strict_types=1);

namespace App\Domain\Pixelforge\Data;

final readonly class ProviderUsage
{
    public function __construct(
        public int $inputTextTokens,
        public int $inputImageTokens,
        public int $outputTokens,
        public int $reasoningTokens,
        public int $totalTokens,
    ) {}

    /**
     * @param  array<string, mixed>|null  $usage
     */
    public static function fromArray(?array $usage): ?self
    {
        if ($usage === null) {
            return null;
        }

        return new self(
            inputTextTokens: (int) ($usage['input_text_tokens'] ?? 0),
            inputImageTokens: (int) ($usage['input_image_tokens'] ?? 0),
            outputTokens: (int) ($usage['output_tokens'] ?? 0),
            reasoningTokens: (int) ($usage['reasoning_tokens'] ?? 0),
            totalTokens: (int) ($usage['total_tokens'] ?? 0),
        );
    }

    /**
     * @return array<string, int>
     */
    public function toArray(): array
    {
        return [
            'input_text_tokens' => $this->inputTextTokens,
            'input_image_tokens' => $this->inputImageTokens,
            'output_tokens' => $this->outputTokens,
            'reasoning_tokens' => $this->reasoningTokens,
            'total_tokens' => $this->totalTokens,
        ];
    }
}
