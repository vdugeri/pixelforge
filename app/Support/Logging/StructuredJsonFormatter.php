<?php

declare(strict_types=1);

namespace App\Support\Logging;

use Monolog\Formatter\JsonFormatter;
use Monolog\LogRecord;

/**
 * Emits one flat JSON object per line so logs are easy to query:
 * timestamp, level, event, message, service/environment/version and all
 * correlation/domain fields at the top level.
 */
final class StructuredJsonFormatter extends JsonFormatter
{
    public function format(LogRecord $record): string
    {
        $normalized = $this->normalizeRecord($record);

        $context = is_array($normalized['context'] ?? null) ? $normalized['context'] : [];
        $extra = is_array($normalized['extra'] ?? null) ? $normalized['extra'] : [];

        $event = $context['event'] ?? $record->message;
        unset($context['event']);

        $data = array_merge(
            [
                'timestamp' => $this->formatDate($record->datetime),
                'level' => strtolower($record->level->getName()),
                'event' => is_string($event) ? $event : $record->message,
                'message' => $record->message,
                'channel' => $record->channel,
            ],
            $extra,
            $context,
        );

        return $this->toJson($data, true).PHP_EOL;
    }
}
