<?php

declare(strict_types=1);

namespace App\Domain\Generation\Data;

use App\Domain\Billing\ValueObjects\NanoUsd;

final readonly class CostEstimate
{
    public function __construct(
        public EstimatedTokens $tokens,
        public NanoUsd $providerCost,
        public NanoUsd $userPrice,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'tokens' => $this->tokens->toArray(),
            'estimated_provider_cost_nano_usd' => $this->providerCost->value,
            'estimated_user_cost_nano_usd' => $this->userPrice->value,
            'estimated_provider_cost_usd' => $this->providerCost->toUsdString(),
            'estimated_user_cost_usd' => $this->userPrice->toUsdString(),
        ];
    }
}
