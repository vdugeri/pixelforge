<?php

declare(strict_types=1);

namespace App\Domain\Generation\Requests;

trait ValidatesGenerationInput
{
    /**
     * @return array<string, mixed>
     */
    protected function generationRules(): array
    {
        return [
            'prompt' => ['required', 'string', 'max:'.config('generation.prompt_max_length', 4000)],
            'size' => ['required', 'string', 'in:'.implode(',', (array) config('generation.sizes', []))],
            'quality' => ['required', 'string', 'in:'.implode(',', (array) config('generation.qualities', []))],
            'reference_image_urls' => ['sometimes', 'array', 'max:'.config('generation.max_reference_images', 4)],
            'reference_image_urls.*' => ['string', 'url:http,https', 'max:2048'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'size.in' => 'Choose one of the supported image sizes.',
            'quality.in' => 'Choose one of the supported quality levels.',
            'reference_image_urls.max' => 'You can use at most :max reference images.',
            'reference_image_urls.*.url' => 'Enter a valid http(s) image URL.',
            'reference_image_urls.*.string' => 'Enter a valid http(s) image URL.',
            'reference_image_urls.*.max' => 'This URL is too long (2048 characters at most).',
        ];
    }
}
