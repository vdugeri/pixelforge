<?php

declare(strict_types=1);

namespace App\Domain\Pixelforge\Commands;

use App\Domain\Pixelforge\Circuit\CircuitBreakerService;
use App\Domain\Pixelforge\Circuit\CircuitOperation;
use App\Domain\Pixelforge\Models\CircuitBreaker;
use Illuminate\Console\Command;

final class CircuitCommand extends Command
{
    protected $signature = 'pixelforge:circuit
        {action=status : status or reset}
        {--operation= : create, read, pricing or usage}
        {--actor=cli : Who triggered a reset}';

    protected $description = 'Inspect or reset Pixelforge circuit breakers.';

    public function handle(CircuitBreakerService $circuit): int
    {
        $action = (string) $this->argument('action');

        if ($action === 'reset') {
            $operation = $this->option('operation');
            $operationEnum = null;

            if (is_string($operation) && $operation !== '') {
                $operationEnum = CircuitOperation::tryFrom($operation);

                if ($operationEnum === null) {
                    $this->error("Unknown operation [{$operation}].");

                    return self::FAILURE;
                }
            }

            $circuit->reset($operationEnum, (string) $this->option('actor'));
            $this->info($operationEnum === null ? 'All circuit breakers reset.' : "Circuit [{$operationEnum->value}] reset.");

            return self::SUCCESS;
        }

        $rows = $circuit->statuses()->map(static fn (CircuitBreaker $breaker): array => [
            $breaker->name,
            $breaker->state,
            (string) $breaker->consecutive_failures,
            $breaker->open_until?->toDateTimeString() ?? '-',
            (string) $breaker->cooldown_seconds,
            $breaker->last_error_code ?? '-',
        ])->all();

        if ($rows === []) {
            $this->info('No circuit breakers recorded yet.');

            return self::SUCCESS;
        }

        $this->table(
            ['Name', 'State', 'Failures', 'Open until', 'Cooldown (s)', 'Last error'],
            $rows,
        );

        return self::SUCCESS;
    }
}
