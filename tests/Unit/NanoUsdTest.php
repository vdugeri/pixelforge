<?php

namespace Tests\Unit;

use App\Domain\Billing\ValueObjects\NanoUsd;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class NanoUsdTest extends TestCase
{
    #[Test]
    public function it_parses_exact_nine_decimal_amounts(): void
    {
        $this->assertSame(373_875_000, NanoUsd::fromUsdString('0.373875000')->value);
        $this->assertSame(169_080_000, NanoUsd::fromUsdString('0.169080000')->value);
        $this->assertSame(-100_000_000, NanoUsd::fromUsdString('-0.100000000')->value);
        $this->assertSame(1_000_000_000, NanoUsd::fromUsdString('1')->value);
    }

    #[Test]
    public function it_converts_per_million_rates_to_nano_per_token(): void
    {
        $this->assertSame(5_000, NanoUsd::ratePerTokenNanoFromUsdPerMillion('5.00'));
        $this->assertSame(10_000, NanoUsd::ratePerTokenNanoFromUsdPerMillion('10.00'));
        $this->assertSame(40_000, NanoUsd::ratePerTokenNanoFromUsdPerMillion('40.00'));
        $this->assertSame(12_500, NanoUsd::ratePerTokenNanoFromUsdPerMillion('12.50'));
    }

    #[Test]
    public function it_applies_markup_with_ceiling_at_nano_precision(): void
    {
        $this->assertSame(
            467_343_750,
            NanoUsd::fromNano(373_875_000)->multiplyPercentCeil(125)->value,
        );

        // 125% of 1 nano is 1.25 nano; we round up so we never undercharge.
        $this->assertSame(2, NanoUsd::fromNano(1)->multiplyPercentCeil(125)->value);
    }

    #[Test]
    public function it_formats_with_a_minimum_of_two_decimals(): void
    {
        $this->assertSame('0.46734375', NanoUsd::fromNano(467_343_750)->toUsdString());
        $this->assertSame('0.00', NanoUsd::zero()->toUsdString());
        $this->assertSame('1.50', NanoUsd::fromNano(1_500_000_000)->toUsdString());
        $this->assertSame('-0.10', NanoUsd::fromNano(-100_000_000)->toUsdString());
        $this->assertSame('0.000000001', NanoUsd::fromNano(1)->toUsdString());
    }

    #[Test]
    public function it_supports_exact_arithmetic(): void
    {
        $a = NanoUsd::fromUsdString('0.169080000');
        $b = NanoUsd::fromUsdString('0.046125000');

        $this->assertSame(215_205_000, $a->add($b)->value);
        $this->assertSame(122_955_000, $a->subtract($b)->value);
        $this->assertSame(-169_080_000, $a->negate()->value);
        $this->assertTrue($a->max($b)->equals($a));
    }
}
