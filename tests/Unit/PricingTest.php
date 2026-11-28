<?php

namespace Tests\Unit;

use App\Domain\Billing\ValueObjects\NanoUsd;
use App\Domain\Generation\Data\GenerationInput;
use App\Domain\Pixelforge\Data\Pricing;
use App\Domain\Pixelforge\Data\ProviderRates;
use App\Domain\Pixelforge\Data\ProviderUsage;
use App\Domain\Pixelforge\Pricing\CostCalculator;
use App\Domain\Pixelforge\Pricing\TokenEstimator;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PixelforgeFixtures;
use Tests\TestCase;

class PricingTest extends TestCase
{
    use PixelforgeFixtures;

    #[Test]
    public function it_computes_actual_cost_from_usage_and_fixed_rates(): void
    {
        $usage = ProviderUsage::fromArray([
            'input_text_tokens' => 12,
            'input_image_tokens' => 765,
            'output_tokens' => 6450,
            'reasoning_tokens' => 3184,
            'total_tokens' => 10411,
        ]);

        $rates = ProviderRates::fromArray($this->pricingPayload()['rates']);
        $calculator = new CostCalculator;

        $providerCost = $calculator->providerCostFromUsage($usage, $rates);

        $this->assertSame(305_510_000, $providerCost->value);
        $this->assertSame('0.30551', $providerCost->toUsdString());
        $this->assertSame(381_887_500, $calculator->userPrice($providerCost)->value);
    }

    #[Test]
    public function it_matches_the_documented_maximum_estimate(): void
    {
        $pricing = Pricing::fromArray($this->pricingPayload());
        $input = new GenerationInput(
            prompt: str_repeat('x', 400),
            size: '1536x1024',
            quality: 'high',
            referenceImageUrls: ['https://example.com/a.png', 'https://example.com/b.png'],
        );

        $tokens = (new TokenEstimator)->estimate($input, $pricing);
        $calculator = new CostCalculator;
        $providerCost = $calculator->estimatedProviderCost($tokens, $pricing);

        $this->assertSame(115, $tokens->inputText);
        $this->assertSame(1_530, $tokens->inputImage);
        $this->assertSame(6_450, $tokens->output);
        $this->assertSame(8_000, $tokens->reasoning);
        $this->assertSame(373_875_000, $providerCost->value);
        $this->assertSame(
            467_343_750,
            $calculator->userPrice($providerCost)->value,
        );
    }

    #[Test]
    public function it_handles_zero_reference_images_and_tiny_prompts(): void
    {
        $pricing = Pricing::fromArray($this->pricingPayload());
        $input = new GenerationInput(prompt: 'a', size: '1024x1024', quality: 'low');

        $tokens = (new TokenEstimator)->estimate($input, $pricing);

        $this->assertSame(2, $tokens->inputText);
        $this->assertSame(0, $tokens->inputImage);
        $this->assertSame(280, $tokens->output);
        $this->assertSame(500, $tokens->reasoning);

        $calculator = new CostCalculator;
        $cost = $calculator->estimatedProviderCost($tokens, $pricing);

        $this->assertTrue($cost->isPositive());
        $this->assertSame(
            $cost->multiplyPercentCeil(125)->value,
            NanoUsd::fromNano($cost->value)->multiplyPercentCeil(125)->value,
        );
    }

    #[Test]
    public function it_computes_a_minimum_estimate_from_the_low_ends_of_the_ranges(): void
    {
        $pricing = Pricing::fromArray($this->pricingPayload());
        $input = new GenerationInput(
            prompt: str_repeat('x', 400),
            size: '1536x1024',
            quality: 'high',
            referenceImageUrls: ['https://example.com/a.png', 'https://example.com/b.png'],
        );

        $tokens = (new TokenEstimator)->estimateMinimum($input, $pricing);
        $calculator = new CostCalculator;
        $providerCost = $calculator->estimatedProviderCost($tokens, $pricing);

        // Text is 15% under the 100-token baseline; reasoning is the quality's minimum.
        $this->assertSame(85, $tokens->inputText);
        $this->assertSame(1_530, $tokens->inputImage);
        $this->assertSame(6_450, $tokens->output);
        $this->assertSame(1_000, $tokens->reasoning);
        $this->assertSame(286_225_000, $providerCost->value);
        $this->assertSame(357_781_250, $calculator->userPrice($providerCost)->value);
    }
}
