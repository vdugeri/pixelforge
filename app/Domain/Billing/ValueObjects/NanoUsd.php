<?php

declare(strict_types=1);

namespace App\Domain\Billing\ValueObjects;

use InvalidArgumentException;
use JsonSerializable;
use Stringable;

/**
 * Exact money amount in nano-USD (1 USD = 1,000,000,000 nano).
 *
 * Every provider cost is exact to nine decimals, and $12.50 per 1M tokens is
 * exactly 12,500 nano per token, so integer arithmetic keeps the ledger exact.
 */
final readonly class NanoUsd implements JsonSerializable, Stringable
{
    public const NANO_PER_USD = 1_000_000_000;

    private const MAX_DECIMALS = 9;

    public function __construct(public int $value) {}

    public static function zero(): self
    {
        return new self(0);
    }

    public static function fromNano(int $nano): self
    {
        return new self($nano);
    }

    public static function fromUsdString(string $usd): self
    {
        $usd = trim($usd);
        $negative = str_starts_with($usd, '-');

        if ($negative) {
            $usd = substr($usd, 1);
        }

        if (! preg_match('/^(\d+)(?:\.(\d+))?$/', $usd, $matches)) {
            throw new InvalidArgumentException("Invalid USD amount: {$usd}");
        }

        $whole = $matches[1];
        $fraction = $matches[2] ?? '';

        if (strlen($fraction) > self::MAX_DECIMALS) {
            $roundUp = (int) $fraction[self::MAX_DECIMALS] >= 5;
            $fraction = substr($fraction, 0, self::MAX_DECIMALS);
        } else {
            $roundUp = false;
        }

        $nano = (int) $whole * self::NANO_PER_USD
            + (int) str_pad($fraction, self::MAX_DECIMALS, '0');

        if ($roundUp) {
            $nano++;
        }

        return new self($negative ? -$nano : $nano);
    }

    /**
     * Converts a "$X per 1M tokens" rate into nano-USD per token.
     */
    public static function ratePerTokenNanoFromUsdPerMillion(string $rate): int
    {
        return intdiv(self::fromUsdString($rate)->value, 1_000_000);
    }

    public function add(self $other): self
    {
        return new self($this->value + $other->value);
    }

    public function subtract(self $other): self
    {
        return new self($this->value - $other->value);
    }

    public function multiply(int $factor): self
    {
        return new self($this->value * $factor);
    }

    public function multiplyPercentCeil(int $percent): self
    {
        $product = $this->value * $percent;

        return new self(intdiv($product, 100) + (($product % 100) > 0 ? 1 : 0));
    }

    public function negate(): self
    {
        return new self(-$this->value);
    }

    public function absolute(): self
    {
        return new self(abs($this->value));
    }

    public function max(self $other): self
    {
        return $this->value >= $other->value ? $this : $other;
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    public function isZero(): bool
    {
        return $this->value === 0;
    }

    public function isPositive(): bool
    {
        return $this->value > 0;
    }

    public function isNegative(): bool
    {
        return $this->value < 0;
    }

    public function toDecimalString(int $decimals = self::MAX_DECIMALS): string
    {
        $decimals = max(0, min(self::MAX_DECIMALS, $decimals));
        $sign = $this->value < 0 ? '-' : '';
        $absolute = abs($this->value);
        $whole = intdiv($absolute, self::NANO_PER_USD);
        $fraction = str_pad((string) ($absolute % self::NANO_PER_USD), self::MAX_DECIMALS, '0', STR_PAD_LEFT);

        if ($decimals === 0) {
            return $sign.$whole;
        }

        return $sign.$whole.'.'.substr($fraction, 0, $decimals);
    }

    public function toUsdString(int $minDecimals = 2, int $maxDecimals = self::MAX_DECIMALS): string
    {
        $minDecimals = max(0, min(self::MAX_DECIMALS, $minDecimals));
        $maxDecimals = max($minDecimals, min(self::MAX_DECIMALS, $maxDecimals));

        $sign = $this->value < 0 ? '-' : '';
        $absolute = abs($this->value);
        $whole = intdiv($absolute, self::NANO_PER_USD);
        $fraction = str_pad((string) ($absolute % self::NANO_PER_USD), self::MAX_DECIMALS, '0', STR_PAD_LEFT);

        $fraction = substr($fraction, 0, $maxDecimals);
        $fraction = rtrim($fraction, '0');
        $fraction = str_pad($fraction, $minDecimals, '0');

        return $fraction === '' ? $sign.$whole : $sign.$whole.'.'.$fraction;
    }

    public function jsonSerialize(): int
    {
        return $this->value;
    }

    public function __toString(): string
    {
        return $this->toUsdString();
    }
}
