<?php

declare(strict_types=1);

namespace App\Domain\Generation\Resources;

use App\Domain\Generation\Models\Generation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Generation
 */
final class GenerationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'prompt' => $this->prompt,
            'size' => $this->size,
            'quality' => $this->quality,
            'status' => $this->status->value,
            'accepted_by_provider' => $this->provider_generation_id !== null,
            'reference_image_urls' => $this->reference_image_urls ?? [],
            'estimated_provider_cost_nano_usd' => $this->estimated_provider_cost_nano_usd,
            'estimated_user_cost_nano_usd' => $this->estimated_user_cost_nano_usd,
            'actual_provider_cost_nano_usd' => $this->actual_provider_cost_nano_usd,
            'actual_user_cost_nano_usd' => $this->actual_user_cost_nano_usd,
            'tokens' => $this->total_tokens === null ? null : [
                'input_text_tokens' => $this->input_text_tokens,
                'input_image_tokens' => $this->input_image_tokens,
                'output_tokens' => $this->output_tokens,
                'reasoning_tokens' => $this->reasoning_tokens,
                'total_tokens' => $this->total_tokens,
            ],
            'image_url' => $this->image_url,
            'image_url_expires_at' => $this->image_url_expires_at?->toIso8601String(),
            'failure_code' => $this->failure_code,
            'failure_message' => $this->failure_message,
            'created_at' => $this->created_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
        ];
    }
}
