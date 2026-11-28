<?php

declare(strict_types=1);

namespace App\Domain\Pixelforge\Circuit;

final readonly class CircuitPermit
{
    public function __construct(
        public string $name,
        public bool $probe = false,
        public bool $bypass = false,
    ) {}
}
