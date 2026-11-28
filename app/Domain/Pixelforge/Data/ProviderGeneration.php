<?php

declare(strict_types=1);

namespace App\Domain\Pixelforge\Data;

use Carbon\CarbonImmutable;

final readonly class ProviderGeneration
{
    /**
     * @param  list<string>  $referenceImages
     * @param  array<string, string>  $metadata
     */
    public function __construct(
        public string $id,
        public string $status,
        public ?string $prompt,
        public ?string $size,
        public ?string $quality,
        public array $referenceImages,
        public array $metadata,
        public ?string $imageUrl,
        public ?CarbonImmutable $imageUrlExpiresAt,
        public ?ProviderUsage $usage,
        public ?ProviderRates $rates,
        public ?string $errorCode,
        public ?string $errorMessage,
        public ?CarbonImmutable $createdAt,
        public ?CarbonImmutable $startedAt,
        public ?CarbonImmutable $completedAt,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $usage = is_array($data['usage'] ?? null) ? $data['usage'] : null;
        $rates = is_array($data['rates'] ?? null) ? $data['rates'] : null;
        $error = is_array($data['error'] ?? null) ? $data['error'] : null;

        return new self(
            id: (string) $data['id'],
            status: (string) $data['status'],
            prompt: isset($data['prompt']) ? (string) $data['prompt'] : null,
            size: isset($data['size']) ? (string) $data['size'] : null,
            quality: isset($data['quality']) ? (string) $data['quality'] : null,
            referenceImages: array_values(array_map('strval', (array) ($data['reference_images'] ?? []))),
            metadata: array_map('strval', (array) ($data['metadata'] ?? [])),
            imageUrl: isset($data['image_url']) ? (string) $data['image_url'] : null,
            imageUrlExpiresAt: self::date($data['image_url_expires_at'] ?? null),
            usage: ProviderUsage::fromArray($usage),
            rates: $rates === null ? null : ProviderRates::fromArray($rates),
            errorCode: isset($error['code']) ? (string) $error['code'] : null,
            errorMessage: isset($error['message']) ? (string) $error['message'] : null,
            createdAt: self::date($data['created_at'] ?? null),
            startedAt: self::date($data['started_at'] ?? null),
            completedAt: self::date($data['completed_at'] ?? null),
        );
    }

    public function reference(): ?string
    {
        $reference = $this->metadata['reference'] ?? null;

        return is_string($reference) && $reference !== '' ? $reference : null;
    }

    public function isQueued(): bool
    {
        return $this->status === 'queued';
    }

    public function isProcessing(): bool
    {
        return $this->status === 'processing';
    }

    public function isSucceeded(): bool
    {
        return $this->status === 'succeeded';
    }

    public function isFailed(): bool
    {
        return $this->status === 'failed';
    }

    public function isTerminal(): bool
    {
        return $this->isSucceeded() || $this->isFailed();
    }

    private static function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        return CarbonImmutable::parse($value)->utc();
    }
}
