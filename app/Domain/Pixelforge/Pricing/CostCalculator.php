<?php

declare(strict_types=1);

namespace App\Domain\Pixelforge\Pricing;

use App\Domain\Billing\ValueObjects\NanoUsd;
use App\Domain\Generation\Data\EstimatedTokens;
use App\Domain\Pixelforge\Data\Pricing;
use App\Domain\Pixelforge\Data\ProviderRates;
use App\Domain\Pixelforge\Data\ProviderUsage;

final class CostCalculator
{
    public function providerCostFromUsage(ProviderUsage $usage, ProviderRates $rates): NanoUsd
    {
        return NanoUsd::fromNano(
            $usage->inputTextTokens * $rates->ratePerTokenNano('input_text_tokens')
            + $usage->inputImageTokens * $rates->ratePerTokenNano('input_image_tokens')
            + $usage->outputTokens * $rates->ratePerTokenNano('output_tokens')
            + $usage->reasoningTokens * $rates->ratePerTokenNano('reasoning_tokens'),
        );
    }

    public function estimatedProviderCost(EstimatedTokens $tokens, Pricing $pricing): NanoUsd
    {
        return NanoUsd::fromNano(
            $tokens->inputText * $pricing->ratePerTokenNano('input_text_tokens')
            + $tokens->inputImage * $pricing->ratePerTokenNano('input_image_tokens')
            + $tokens->output * $pricing->ratePerTokenNano('output_tokens')
            + $tokens->reasoning * $pricing->ratePerTokenNano('reasoning_tokens'),
        );
    }

    public function userPrice(NanoUsd $providerCost, ?int $markupPercent = null): NanoUsd
    {
        $markupPercent ??= (int) config('pixelforge.markup_percent', 25);

        return $providerCost->multiplyPercentCeil(100 + $markupPercent);
    }
}
