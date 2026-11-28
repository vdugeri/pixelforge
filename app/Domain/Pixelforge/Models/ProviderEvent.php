<?php

declare(strict_types=1);

namespace App\Domain\Pixelforge\Models;

use Illuminate\Database\Eloquent\Model;

final class ProviderEvent extends Model
{
    protected $fillable = [
        'provider_event_id',
        'type',
        'provider_generation_id',
        'generation_reference',
        'delivery_attempt',
        'payload',
        'received_at',
        'processed_at',
        'attempts',
        'last_error',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'delivery_attempt' => 'integer',
            'attempts' => 'integer',
            'received_at' => 'immutable_datetime',
            'processed_at' => 'immutable_datetime',
        ];
    }

    public function isProcessed(): bool
    {
        return $this->processed_at !== null;
    }
}
