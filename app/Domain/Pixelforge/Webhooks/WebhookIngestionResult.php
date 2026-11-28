<?php

declare(strict_types=1);

namespace App\Domain\Pixelforge\Webhooks;

enum WebhookIngestionResult
{
    case Accepted;
    case Duplicate;
}
