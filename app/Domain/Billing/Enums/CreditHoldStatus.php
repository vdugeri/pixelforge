<?php

declare(strict_types=1);

namespace App\Domain\Billing\Enums;

enum CreditHoldStatus: string
{
    case Active = 'active';
    case Captured = 'captured';
    case Released = 'released';
}
