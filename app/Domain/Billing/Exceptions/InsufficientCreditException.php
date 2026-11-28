<?php

declare(strict_types=1);

namespace App\Domain\Billing\Exceptions;

use RuntimeException;

final class InsufficientCreditException extends RuntimeException
{
    public function __construct(
        public readonly int $requiredNanoUsd,
        public readonly int $availableNanoUsd,
    ) {
        parent::__construct('Insufficient credit. Buy credits to continue.');
    }
}
