<?php

declare(strict_types=1);

namespace App\Domain\Pixelforge\Circuit;

use App\Domain\Pixelforge\Exceptions\CircuitOpenException;
use App\Domain\Pixelforge\Models\CircuitBreaker;
use App\Domain\Pixelforge\Repositories\CircuitBreakerRepository;
use App\Support\Logging\LogContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class CircuitBreakerService
{
    public function __construct(private readonly CircuitBreakerRepository $repository) {}

    public function enabled(): bool
    {
        return (bool) config('pixelforge.circuit_breaker.enabled', true);
    }

    public function nameFor(CircuitOperation $operation): string
    {
        $keyFingerprint = substr(hash('sha256', (string) config('pixelforge.api_key')), 0, 12);

        return $operation->value.'#'.$keyFingerprint;
    }

    /**
     * @throws CircuitOpenException
     */
    public function acquire(CircuitOperation $operation): CircuitPermit
    {
        $name = $this->nameFor($operation);

        if (! $this->enabled()) {
            return new CircuitPermit($name, bypass: true);
        }

        return DB::transaction(function () use ($name): CircuitPermit {
            $circuit = $this->lockOrCreate($name);
            $now = now();

            if ($circuit->state === 'open') {
                if ($circuit->open_until !== null && $circuit->open_until->isFuture()) {
                    Log::info('circuit.rejected', [
                        'event' => 'circuit.rejected',
                        'circuit_name' => $name,
                        'circuit_state' => 'open',
                        'circuit_failures' => $circuit->consecutive_failures,
                        'open_until' => $circuit->open_until->toIso8601String(),
                    ]);

                    throw new CircuitOpenException($name, CarbonImmutable::instance($circuit->open_until));
                }

                $circuit->state = 'half_open';
                $circuit->probe_started_at = $now;
                $this->repository->save($circuit);

                LogContext::withCircuit($name, 'half_open', $circuit->consecutive_failures);

                Log::info('circuit.half_opened', [
                    'event' => 'circuit.half_opened',
                    'circuit_name' => $name,
                    'circuit_state' => 'half_open',
                    'circuit_failures' => $circuit->consecutive_failures,
                    'opened_at' => $circuit->opened_at?->toIso8601String(),
                ]);

                return new CircuitPermit($name, probe: true);
            }

            if ($circuit->state === 'half_open') {
                $leaseSeconds = (int) config('pixelforge.circuit_breaker.half_open_lease_seconds', 20);
                $leaseEndsAt = $circuit->probe_started_at?->copy()->addSeconds($leaseSeconds);

                if ($leaseEndsAt !== null && $leaseEndsAt->isFuture()) {
                    throw new CircuitOpenException($name, CarbonImmutable::instance($leaseEndsAt));
                }

                $circuit->probe_started_at = $now;
                $this->repository->save($circuit);

                return new CircuitPermit($name, probe: true);
            }

            return new CircuitPermit($name);
        });
    }

    public function recordOutcome(CircuitPermit $permit, bool $outage, ?string $errorCode = null): void
    {
        if ($permit->bypass) {
            return;
        }

        DB::transaction(function () use ($permit, $outage, $errorCode): void {
            $circuit = $this->repository->lockByName($permit->name);

            if ($circuit === null) {
                return;
            }

            // A result from a call that started before the breaker opened, or a
            // non-probe result during half-open, must not change state.
            if ($circuit->state === 'open' && ! $permit->probe) {
                return;
            }

            if ($circuit->state === 'half_open' && ! $permit->probe) {
                return;
            }

            $now = now();

            if (! $outage) {
                $previousState = $circuit->state;

                $circuit->state = 'closed';
                $circuit->consecutive_failures = 0;
                $circuit->cooldown_seconds = (int) config('pixelforge.circuit_breaker.cooldown_seconds', 30);
                $circuit->opened_at = null;
                $circuit->open_until = null;
                $circuit->probe_started_at = null;
                $circuit->last_success_at = $now;
                $circuit->last_error_code = null;
                $this->repository->save($circuit);

                LogContext::withCircuit($permit->name, 'closed', 0);

                if ($previousState !== 'closed') {
                    Log::info('circuit.closed', [
                        'event' => 'circuit.closed',
                        'circuit_name' => $permit->name,
                        'circuit_state' => 'closed',
                        'previous_state' => $previousState,
                    ]);
                }

                return;
            }

            $previousFailure = $circuit->last_failure_at;
            $windowSeconds = (int) config('pixelforge.circuit_breaker.failure_window_seconds', 60);
            $withinWindow = $previousFailure !== null
                && abs($now->getTimestamp() - $previousFailure->getTimestamp()) <= $windowSeconds;

            $circuit->consecutive_failures = $withinWindow
                ? $circuit->consecutive_failures + 1
                : 1;
            $circuit->last_failure_at = $now;
            $circuit->last_error_code = $errorCode;

            if ($circuit->state === 'half_open') {
                $this->open($circuit, doubleCooldown: true);
            } elseif ($circuit->consecutive_failures >= (int) config('pixelforge.circuit_breaker.failure_threshold', 5)) {
                $this->open($circuit, doubleCooldown: false);
            } else {
                $this->repository->save($circuit);
            }
        });
    }

    public function isOpen(CircuitOperation $operation): bool
    {
        if (! $this->enabled()) {
            return false;
        }

        $circuit = $this->repository->findByName($this->nameFor($operation));

        if ($circuit === null) {
            return false;
        }

        if ($circuit->state === 'open') {
            return $circuit->open_until === null || $circuit->open_until->isFuture();
        }

        if ($circuit->state === 'half_open') {
            $leaseSeconds = (int) config('pixelforge.circuit_breaker.half_open_lease_seconds', 20);

            return $circuit->probe_started_at !== null
                && $circuit->probe_started_at->copy()->addSeconds($leaseSeconds)->isFuture();
        }

        return false;
    }

    /**
     * @return Collection<int, CircuitBreaker>
     */
    public function statuses(): Collection
    {
        return $this->repository->all();
    }

    public function reset(?CircuitOperation $operation = null, string $actor = 'manual'): void
    {
        if ($operation === null) {
            $this->repository->closeAll();
        } else {
            DB::transaction(function () use ($operation): void {
                $name = $this->nameFor($operation);
                $circuit = $this->repository->lockByName($name);

                if ($circuit === null) {
                    return;
                }

                $circuit->state = 'closed';
                $circuit->consecutive_failures = 0;
                $circuit->cooldown_seconds = (int) config('pixelforge.circuit_breaker.cooldown_seconds', 30);
                $circuit->opened_at = null;
                $circuit->open_until = null;
                $circuit->probe_started_at = null;
                $circuit->last_error_code = null;
                $this->repository->save($circuit);
            });
        }

        Log::warning('circuit.reset', [
            'event' => 'circuit.reset',
            'circuit_name' => $operation?->value ?? 'all',
            'actor' => $actor,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function snapshot(): array
    {
        return $this->statuses()
            ->map(static fn (CircuitBreaker $circuit): array => [
                'name' => $circuit->name,
                'state' => $circuit->state,
                'failures' => $circuit->consecutive_failures,
                'open_until' => $circuit->open_until?->toIso8601String(),
                'last_error_code' => $circuit->last_error_code,
            ])
            ->all();
    }

    private function lockOrCreate(string $name): CircuitBreaker
    {
        $circuit = $this->repository->lockByName($name);

        if ($circuit !== null) {
            return $circuit;
        }

        $this->repository->firstOrCreate($name);

        return $this->repository->lockByName($name)
            ?? $this->repository->firstOrCreate($name);
    }

    private function open(CircuitBreaker $circuit, bool $doubleCooldown): void
    {
        $baseCooldown = (int) config('pixelforge.circuit_breaker.cooldown_seconds', 30);
        $maxCooldown = (int) config('pixelforge.circuit_breaker.max_cooldown_seconds', 300);

        $circuit->cooldown_seconds = $doubleCooldown
            ? min($maxCooldown, max($baseCooldown, $circuit->cooldown_seconds * 2))
            : $baseCooldown;

        $circuit->state = 'open';
        $circuit->opened_at = now();
        $circuit->open_until = now()->addSeconds($circuit->cooldown_seconds);
        $circuit->probe_started_at = null;
        $this->repository->save($circuit);

        LogContext::withCircuit($circuit->name, 'open', $circuit->consecutive_failures);

        Log::warning('circuit.opened', [
            'event' => 'circuit.opened',
            'circuit_name' => $circuit->name,
            'circuit_state' => 'open',
            'circuit_failures' => $circuit->consecutive_failures,
            'cooldown_seconds' => $circuit->cooldown_seconds,
            'open_until' => $circuit->open_until->toIso8601String(),
            'error_code' => $circuit->last_error_code,
        ]);
    }
}
