<?php

declare(strict_types=1);

namespace App\Domain\Pixelforge\Pricing;

use App\Domain\Pixelforge\Data\Pricing;

interface PricingClient
{
    public function fetch(): Pricing;
}
