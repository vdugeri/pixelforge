<?php

declare(strict_types=1);

namespace App\Domain\Generation\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class EstimateGenerationRequest extends FormRequest
{
    use ValidatesGenerationInput;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->generationRules();
    }
}
