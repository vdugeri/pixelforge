<?php

declare(strict_types=1);

namespace App\Support\Logging;

use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

final class ServiceMetadataProcessor implements ProcessorInterface
{
    public function __invoke(LogRecord $record): LogRecord
    {
        return $record->with(extra: array_merge([
            'service' => (string) config('logging.service', 'prompt-edit'),
            'environment' => app()->environment(),
            'version' => (string) config('app.version', 'dev'),
        ], $record->extra));
    }
}
