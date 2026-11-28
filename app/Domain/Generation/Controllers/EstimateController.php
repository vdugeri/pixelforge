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
            $estimate = $this->generations->estimate(
                GenerationInput::fromArray($request->validated()),
            );
        } catch (PricingUnavailableException) {
            return response()->json([
                'message' => 'Pricing is temporarily unavailable. Try again shortly.',
            ], 503);
        }

        return response()->json([
            'data' => $estimate->toArray(),
            'markup_percent' => (int) config('pixelforge.markup_percent'),
            'disclaimer' => 'Estimated maximum. You are charged the actual amount after the generation completes.',
        ]);
    }
}
