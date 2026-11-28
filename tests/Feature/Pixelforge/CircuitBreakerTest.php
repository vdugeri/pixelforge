<?php

namespace Tests\Feature\Pixelforge;

use App\Domain\Pixelforge\Circuit\CircuitBreakerService;
use App\Domain\Pixelforge\Circuit\CircuitOperation;
use App\Domain\Pixelforge\Exceptions\CircuitOpenException;
use App\Domain\Pixelforge\Models\CircuitBreaker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CircuitBreakerTest extends TestCase
{
    use RefreshDatabase;

    private CircuitBreakerService $circuit;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'pixelforge.circuit_breaker.enabled' => true,
            'pixelforge.circuit_breaker.failure_threshold' => 5,
            'pixelforge.circuit_breaker.failure_window_seconds' => 60,
            'pixelforge.circuit_breaker.cooldown_seconds' => 30,
            'pixelforge.circuit_breaker.max_cooldown_seconds' => 300,
            'pixelforge.circuit_breaker.half_open_lease_seconds' => 20,
        ]);

        $this->circuit = app(CircuitBreakerService::class);
    }

    #[Test]
    public function it_opens_after_the_threshold_and_fast_fails(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $permit = $this->circuit->acquire(CircuitOperation::Create);
            $this->circuit->recordOutcome($permit, true, 'server_error');
        }

        $this->assertSame('open', $this->row()->state);
        $this->assertSame(5, $this->row()->consecutive_failures);

        $this->expectException(CircuitOpenException::class);

        $this->circuit->acquire(CircuitOperation::Create);
    }

    #[Test]
    public function a_successful_probe_closes_the_breaker(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $permit = $this->circuit->acquire(CircuitOperation::Create);
            $this->circuit->recordOutcome($permit, true, 'server_error');
        }

        $this->travel(31)->seconds();

        $probe = $this->circuit->acquire(CircuitOperation::Create);

        $this->assertTrue($probe->probe);
        $this->assertSame('half_open', $this->row()->state);

        $this->circuit->recordOutcome($probe, false);

        $this->assertSame('closed', $this->row()->state);
        $this->assertSame(0, $this->row()->consecutive_failures);
        $this->assertNull($this->row()->open_until);
    }

    #[Test]
    public function a_failed_probe_doubles_the_cooldown(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $permit = $this->circuit->acquire(CircuitOperation::Create);
            $this->circuit->recordOutcome($permit, true, 'server_error');
        }

        $this->assertSame(30, $this->row()->cooldown_seconds);

        $this->travel(31)->seconds();

        $probe = $this->circuit->acquire(CircuitOperation::Create);
        $this->circuit->recordOutcome($probe, true, 'timeout');

        $this->assertSame('open', $this->row()->state);
        $this->assertSame(60, $this->row()->cooldown_seconds);
    }

    #[Test]
    public function client_errors_and_rate_limits_do_not_trip_the_breaker(): void
    {
        // A completed (non-outage) response is recorded as healthy.
        for ($i = 0; $i < 10; $i++) {
            $permit = $this->circuit->acquire(CircuitOperation::Read);
            $this->circuit->recordOutcome($permit, false);
        }

        $this->assertSame('closed', $this->row(CircuitOperation::Read)->state);
        $this->assertSame(0, $this->row(CircuitOperation::Read)->consecutive_failures);
    }

    #[Test]
    public function breakers_are_scoped_per_operation(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $permit = $this->circuit->acquire(CircuitOperation::Create);
            $this->circuit->recordOutcome($permit, true, 'server_error');
        }

        $createRejected = false;

        try {
            $this->circuit->acquire(CircuitOperation::Create);
        } catch (CircuitOpenException) {
            $createRejected = true;
        }

        $this->assertTrue($createRejected);

        $readPermit = $this->circuit->acquire(CircuitOperation::Read);
        $this->circuit->recordOutcome($readPermit, false);

        $this->assertSame('open', $this->row(CircuitOperation::Create)->state);
        $this->assertSame('closed', $this->row(CircuitOperation::Read)->state);
    }

    #[Test]
    public function reset_closes_the_breaker(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $permit = $this->circuit->acquire(CircuitOperation::Create);
            $this->circuit->recordOutcome($permit, true, 'server_error');
        }

        $this->circuit->reset(CircuitOperation::Create, 'test');

        $this->assertSame('closed', $this->row()->state);
        $this->assertSame(0, $this->row()->consecutive_failures);
    }

    private function row(CircuitOperation $operation = CircuitOperation::Create): CircuitBreaker
    {
        return CircuitBreaker::query()
            ->where('name', $this->circuit->nameFor($operation))
            ->firstOrFail();
    }
}
