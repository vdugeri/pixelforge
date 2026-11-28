<?php

declare(strict_types=1);

namespace App\Domain\Pixelforge\Pricing;

use App\Domain\Generation\Data\EstimatedTokens;
use App\Domain\Generation\Data\GenerationInput;
use App\Domain\Pixelforge\Data\Pricing;

final class TokenEstimator
{
    public function estimate(GenerationInput $input, Pricing $pricing): EstimatedTokens
    {
        $baseTextTokens = (int) ceil($input->promptCharacters() / $pricing->charactersPerTextToken);

        // Conservative maximum: the provider's actual count is within ±15%.
        $textTokens = (int) ceil($baseTextTokens * (100 + $pricing->textVariancePercent) / 100);
        $imageTokens = $pricing->perReferenceImageTokens * $input->referenceCount();
        $outputTokens = $pricing->outputTokens($input->quality, $input->size);
        $reasoningTokens = $pricing->reasoningMax($input->quality);

        return new EstimatedTokens(
            inputText: $textTokens,
            inputImage: $imageTokens,
            output: $outputTokens,
            reasoning: $reasoningTokens,
            total: $textTokens + $imageTokens + $outputTokens + $reasoningTokens,
        );
    }
}
