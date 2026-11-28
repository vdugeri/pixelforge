<?php

declare(strict_types=1);

namespace App\Domain\Generation\Models;

use App\Domain\Generation\Data\GenerationInput;
use App\Domain\Generation\Enums\GenerationStatus;
use Illuminate\Database\Eloquent\Model;

final class Generation extends Model
{
    protected $fillable = [
        'reference',
        'user_id',
        'prompt',
        'size',
        'quality',
        'reference_image_urls',
        'status',
        'provider_generation_id',
        'provider_key_fingerprint',
        'provider_rates',
        'submit_attempts',
        'estimated_provider_cost_nano_usd',
        'estimated_user_cost_nano_usd',
        'actual_provider_cost_nano_usd',
        'actual_user_cost_nano_usd',
        'input_text_tokens',
        'input_image_tokens',
        'output_tokens',
        'reasoning_tokens',
        'total_tokens',
        'image_url',
        'image_url_expires_at',
        'failure_code',
        'failure_message',
        'submitted_at',
        'provider_started_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => GenerationStatus::class,
            'reference_image_urls' => 'array',
            'provider_rates' => 'array',
            'submit_attempts' => 'integer',
            'estimated_provider_cost_nano_usd' => 'integer',
            'estimated_user_cost_nano_usd' => 'integer',
            'actual_provider_cost_nano_usd' => 'integer',
            'actual_user_cost_nano_usd' => 'integer',
            'input_text_tokens' => 'integer',
            'input_image_tokens' => 'integer',
            'output_tokens' => 'integer',
            'reasoning_tokens' => 'integer',
            'total_tokens' => 'integer',
            'image_url_expires_at' => 'immutable_datetime',
            'submitted_at' => 'immutable_datetime',
            'provider_started_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
        ];
    }

    public function input(): GenerationInput
    {
        return new GenerationInput(
            prompt: $this->prompt,
            size: $this->size,
            quality: $this->quality,
            referenceImageUrls: array_values(array_map('strval', (array) $this->reference_image_urls)),
        );
    }

    public function isTerminal(): bool
    {
        return $this->status->isTerminal();
    }
}
