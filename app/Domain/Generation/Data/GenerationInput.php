<?php

declare(strict_types=1);

namespace App\Domain\Generation\Data;

final readonly class GenerationInput
{
    /**
     * @param  list<string>  $referenceImageUrls
     */
    public function __construct(
        public string $prompt,
        public string $size,
        public string $quality,
        public array $referenceImageUrls = [],
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            prompt: (string) $data['prompt'],
            size: (string) ($data['size'] ?? config('generation.default_size', '1024x1024')),
            quality: (string) ($data['quality'] ?? config('generation.default_quality', 'medium')),
            referenceImageUrls: array_values(array_map('strval', (array) ($data['reference_image_urls'] ?? []))),
        );
    }

    public function promptCharacters(): int
    {
        return mb_strlen($this->prompt);
    }

    public function referenceCount(): int
    {
        return count($this->referenceImageUrls);
    }

    /**
     * @return array<string, mixed>
     */
    public function providerPayload(string $reference): array
    {
        $payload = [
            'prompt' => $this->prompt,
            'size' => $this->size,
            'quality' => $this->quality,
            'metadata' => ['reference' => $reference],
        ];

        if ($this->referenceImageUrls !== []) {
            $payload['reference_images'] = $this->referenceImageUrls;
        }

        return $payload;
    }
}
