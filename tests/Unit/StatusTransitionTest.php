<?php

namespace Tests\Unit;

use App\Domain\Generation\Actions\ApplyStatusTransition;
use App\Domain\Generation\Enums\GenerationStatus;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class StatusTransitionTest extends TestCase
{
    #[Test]
    public function it_only_moves_forward(): void
    {
        $transition = new ApplyStatusTransition;

        $this->assertSame(
            GenerationStatus::Processing,
            $transition(GenerationStatus::Queued, GenerationStatus::Processing),
        );
        $this->assertSame(
            GenerationStatus::Succeeded,
            $transition(GenerationStatus::Processing, GenerationStatus::Succeeded),
        );
        // Fast completion can skip processing.
        $this->assertSame(
            GenerationStatus::Succeeded,
            $transition(GenerationStatus::Queued, GenerationStatus::Succeeded),
        );
        $this->assertNull(
            $transition(GenerationStatus::Processing, GenerationStatus::Queued),
        );
    }

    #[Test]
    public function terminal_states_are_immutable(): void
    {
        $transition = new ApplyStatusTransition;

        $this->assertNull(
            $transition(GenerationStatus::Succeeded, GenerationStatus::Processing),
        );
        $this->assertNull(
            $transition(GenerationStatus::Succeeded, GenerationStatus::Failed),
        );
        $this->assertNull(
            $transition(GenerationStatus::Failed, GenerationStatus::Succeeded),
        );
        $this->assertNull(
            $transition(GenerationStatus::Succeeded, GenerationStatus::Succeeded),
        );
    }
}
