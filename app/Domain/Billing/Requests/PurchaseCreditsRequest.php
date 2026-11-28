<?php

declare(strict_types=1);

namespace App\Domain\Billing\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class PurchaseCreditsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'amount_nano_usd' => [
                'required',
                'integer',
                Rule::in((array) config('billing.purchase_presets_nano_usd', [])),
            ],
        ];
    }
}
