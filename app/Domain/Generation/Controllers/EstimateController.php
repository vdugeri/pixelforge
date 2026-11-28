<?php

declare(strict_types=1);

namespace App\Domain\Generation\Controllers;

use App\Domain\Generation\Data\GenerationInput;
use App\Domain\Generation\Requests\EstimateGenerationRequest;
use App\Domain\Generation\Services\GenerationService;
use App\Domain\Pixelforge\Exceptions\PricingUnavailableException;
use Illuminate\Http\JsonResponse;

final class EstimateController
{
    public function __construct(private readonly GenerationService $generations) {}

    public function __invoke(EstimateGenerationRequest $request): JsonResponse
    {
        try {
            $input = GenerationInput::fromArray($request->validated());
            $estimate = $this->generations->estimate($input);
            $options = $this->generations->estimateOptions($input);
        } catch (PricingUnavailableException) {
            return response()->json([
                'message' => 'Pricing is temporarily unavailable. Try again shortly.',
            ], 503);
        }

        return response()->json([
            'data' => $estimate->toArray(),
            'range' => $options[$input->quality] ?? null,
            'quality_options' => $options,
            'markup_percent' => (int) config('pixelforge.markup_percent'),
            'disclaimer' => 'Estimated maximum. You are charged the actual amount after the generation completes.',
        ]);
    }
}
