<?php

declare(strict_types=1);

namespace App\Domain\Generation\Exceptions;

use RuntimeException;

final class OrphanedGenerationException extends RuntimeException
{
    public function __construct(
        public readonly ?string $reference,
        public readonly ?string $providerGenerationId,
    ) {
        parent::__construct('Provider event does not match a known generation yet.');
    }
}
