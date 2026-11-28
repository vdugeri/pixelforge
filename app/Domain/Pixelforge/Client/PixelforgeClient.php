<?php

declare(strict_types=1);

namespace App\Domain\Pixelforge\Client;

use App\Domain\Generation\Data\GenerationInput;
use App\Domain\Pixelforge\Data\ProviderGeneration;
use App\Domain\Pixelforge\Data\UsageReport;
use Carbon\CarbonImmutable;

interface PixelforgeClient
{
    public function createGeneration(
        GenerationInput $input,
        string $idempotencyKey,
        string $reference,
    ): ProviderGeneration;

    public function getGeneration(string $providerGenerationId): ProviderGeneration;

    public function usage(CarbonImmutable $start, CarbonImmutable $end): UsageReport;
}
