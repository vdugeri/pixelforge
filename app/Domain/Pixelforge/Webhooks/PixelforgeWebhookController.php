<?php

declare(strict_types=1);

namespace App\Domain\Pixelforge\Webhooks;

use App\Domain\Pixelforge\Exceptions\InvalidWebhookPayloadException;
use App\Domain\Pixelforge\Exceptions\InvalidWebhookSignatureException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

final class PixelforgeWebhookController
{
    public function __construct(private readonly PixelforgeWebhookService $webhooks) {}

    public function __invoke(Request $request): Response
    {
        try {
            $this->webhooks->ingest(
                rawBody: $request->getContent(),
                signatureHeader: $request->header('Pixelforge-Signature'),
                eventIdHeader: $request->header('Pixelforge-Event-Id'),
                eventTypeHeader: $request->header('Pixelforge-Event-Type'),
                deliveryAttempt: is_numeric($request->header('Pixelforge-Delivery-Attempt'))
                    ? (int) $request->header('Pixelforge-Delivery-Attempt')
                    : null,
            );
        } catch (InvalidWebhookSignatureException|InvalidWebhookPayloadException $exception) {
            Log::warning('webhook.rejected', [
                'event' => 'webhook.rejected',
                'reason' => $exception->providerCode,
            ]);

            return response('', 400);
        }

        return response()->noContent();
    }
}
