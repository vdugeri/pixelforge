<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Models;

use Illuminate\Database\Eloquent\Model;

final class ProviderUsageRecord extends Model
{
    protected $fillable = [
        'usage_date',
        'generations',
        'input_text_tokens',
        'input_image_tokens',
        'output_tokens',
        'reasoning_tokens',
        'provider_cost_usd',
        'provider_cost_nano_usd',
        'raw',
        'synced_at',
    ];

    protected function casts(): array
    {
        return [
            'usage_date' => 'date',
            'generations' => 'integer',
            'input_text_tokens' => 'integer',
            'input_image_tokens' => 'integer',
            'output_tokens' => 'integer',
            'reasoning_tokens' => 'integer',
            'provider_cost_nano_usd' => 'integer',
            'raw' => 'array',
            'synced_at' => 'immutable_datetime',
        ];
    }
}
