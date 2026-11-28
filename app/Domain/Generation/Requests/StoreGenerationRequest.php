<?php

declare(strict_types=1);

namespace App\Domain\Generation\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class StoreGenerationRequest extends FormRequest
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

    protected function prepareForValidation(): void
    {
        $references = array_values(array_filter(
            (array) $this->input('reference_image_urls', []),
            static fn (mixed $url): bool => is_string($url) && trim($url) !== '',
        ));

        $this->merge(['reference_image_urls' => $references]);
    }
}
