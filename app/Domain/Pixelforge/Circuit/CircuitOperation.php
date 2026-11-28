<?php

declare(strict_types=1);

namespace App\Domain\Pixelforge\Circuit;

enum CircuitOperation: string
{
    case Create = 'create';
    case Read = 'read';
    case Pricing = 'pricing';
    case Usage = 'usage';
}
