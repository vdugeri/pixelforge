<?php

declare(strict_types=1);

namespace App\Domain\Billing\Enums;

enum LedgerEntryType: string
{
    case GenerationCharge = 'generation_charge';
    case CreditPurchase = 'credit_purchase';
    case Adjustment = 'adjustment';
}
