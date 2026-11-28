<?php

declare(strict_types=1);

namespace App\Support\Logging;

use Illuminate\Support\Facades\Context;

final class LogContext
{
    public static function requestId(): ?string
    {
        $id = Context::get('request_id');

        return is_string($id) ? $id : null;
    }

    public static function withGeneration(int $id, string $reference, ?string $providerGenerationId = null): void
    {
        Context::add([
            'generation_id' => $id,
            'reference' => $reference,
        ]);

        if ($providerGenerationId !== null) {
            Context::add('provider_generation_id', $providerGenerationId);
        }
    }

    public static function withProviderEvent(
        string $eventId,
        ?string $reference = null,
        ?string $providerGenerationId = null,
        ?string $type = null,
    ): void {
        Context::add(array_filter([
            'provider_event_id' => $eventId,
            'reference' => $reference,
            'provider_generation_id' => $providerGenerationId,
        ], static fn (mixed $value): bool => $value !== null));

        if ($type !== null) {
            Context::add('provider_event_type', $type);
        }
    }

    public static function withCircuit(string $name, string $state, ?int $failures = null): void
    {
        Context::add(array_filter([
            'circuit_name' => $name,
            'circuit_state' => $state,
            'circuit_failures' => $failures,
        ], static fn (mixed $value): bool => $value !== null));
    }
}
