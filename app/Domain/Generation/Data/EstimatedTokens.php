<?php

declare(strict_types=1);

namespace App\Domain\Generation\Data;

final readonly class EstimatedTokens
{
    public function __construct(
        public int $inputText,
        public int $inputImage,
        public int $output,
        public int $reasoning,
        public int $total,
    ) {}

    /**
     * @return array<string, int>
     */
    public function toArray(): array
    {
        return [
            'input_text_tokens' => $this->inputText,
            'input_image_tokens' => $this->inputImage,
            'output_tokens' => $this->output,
            'reasoning_tokens' => $this->reasoning,
            'total_tokens' => $this->total,
        ];
    }
}
