<?php

declare(strict_types=1);

namespace App\Domain\Pixelforge\Models;

use Illuminate\Database\Eloquent\Model;

final class CircuitBreaker extends Model
{
    protected $primaryKey = 'name';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'name',
        'state',
        'consecutive_failures',
        'cooldown_seconds',
        'opened_at',
        'open_until',
        'probe_started_at',
        'last_failure_at',
        'last_success_at',
        'last_error_code',
    ];

    protected function casts(): array
    {
        return [
            'consecutive_failures' => 'integer',
            'cooldown_seconds' => 'integer',
            'opened_at' => 'datetime',
            'open_until' => 'datetime',
            'probe_started_at' => 'datetime',
            'last_failure_at' => 'datetime',
            'last_success_at' => 'datetime',
        ];
    }
}
