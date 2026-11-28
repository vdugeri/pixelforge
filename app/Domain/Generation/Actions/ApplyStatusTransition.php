<?php

declare(strict_types=1);

namespace App\Domain\Generation\Actions;

use App\Domain\Generation\Enums\GenerationStatus;

/**
 * Forward-only state machine shared by webhooks and polling.
 */
final class ApplyStatusTransition
{
    public function __invoke(GenerationStatus $current, GenerationStatus $incoming): ?GenerationStatus
    {
        if ($current->isTerminal()) {
            return null;
        }

        if ($incoming === $current) {
            return null;
        }

        if ($incoming->rank() > $current->rank()) {
            return $incoming;
        }

        return null;
    }
}
