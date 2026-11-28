<?php

declare(strict_types=1);

namespace App\Domain\Billing\Models;

use App\Domain\Billing\Enums\CreditHoldStatus;
use App\Domain\Generation\Models\Generation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class CreditHold extends Model
{
    protected $fillable = [
        'user_id',
        'generation_id',
        'amount_nano_usd',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'amount_nano_usd' => 'integer',
            'status' => CreditHoldStatus::class,
        ];
    }

    /**
     * @return BelongsTo<Generation, self>
     */
    public function generation(): BelongsTo
    {
        return $this->belongsTo(Generation::class);
    }
}
