<?php

declare(strict_types=1);

namespace App\Domain\Generation\Actions;

use App\Domain\Billing\ValueObjects\NanoUsd;
use App\Domain\Generation\Data\CostEstimate;
use App\Domain\Generation\Data\GenerationInput;
use App\Domain\Pixelforge\Data\Pricing;
use App\Domain\Pixelforge\Pricing\CostCalculator;
use App\Domain\Pixelforge\Pricing\TokenEstimator;

final class EstimateGenerationCost
{
    public function __construct(
        private readonly TokenEstimator $estimator,
        private readonly CostCalculator $calculator,
    ) {}

    public function __invoke(GenerationInput $input, Pricing $pricing): CostEstimate
    {
        $tokens = $this->estimator->estimate($input, $pricing);
        $providerCost = $this->calculator->estimatedProviderCost($tokens, $pricing);
        $userPrice = $this->calculator->userPrice($providerCost);

        return new CostEstimate($tokens, $providerCost, $userPrice);
    }

    /**
     * Lowest plausible price the user could be charged.
     */
    public function minimum(GenerationInput $input, Pricing $pricing): NanoUsd
    {
        $tokens = $this->estimator->estimateMinimum($input, $pricing);

        return $this->calculator->userPrice(
            $this->calculator->estimatedProviderCost($tokens, $pricing),
        );
    }
}
