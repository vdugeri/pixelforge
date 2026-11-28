<?php

declare(strict_types=1);

namespace App\Domain\Generation\Services;

use App\Domain\Generation\Enums\GenerationStatus;
use App\Domain\Generation\Models\Generation;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Fetches a finished image from the provider so the browser can save it as a
 * file. A plain cross-origin link cannot force a download, and the provider's
 * URLs expire after 24 hours, so this is the user's way to keep what they paid for.
 */
final class GenerationImageService
{
    private const EXTENSIONS = [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
    ];

    /**
     * Whether the generation has an image URL we are willing to fetch at all.
     * Only https URLs are fetched, so a bad value can never point us at an
     * internal address over plain http.
     */
    public function isDownloadable(Generation $generation): bool
    {
        return $generation->status === GenerationStatus::Succeeded
            && is_string($generation->image_url)
            && str_starts_with($generation->image_url, 'https://');
    }

    public function isExpired(Generation $generation): bool
    {
        return $generation->image_url_expires_at !== null
            && $generation->image_url_expires_at->isPast();
    }

    /**
     * @return array{body: string, mime: string, filename: string}|null null when the provider no longer serves it
     */
    public function fetch(Generation $generation): ?array
    {
        try {
            $response = Http::timeout(20)
                ->withOptions(['allow_redirects' => ['max' => 3, 'protocols' => ['https']]])
                ->get((string) $generation->image_url);
        } catch (Throwable $exception) {
            Log::warning('generation.image_fetch_failed', [
                'event' => 'generation.image_fetch_failed',
                'generation_id' => $generation->getKey(),
                'exception_class' => $exception::class,
            ]);

            return null;
        }

        if ($response->failed()) {
            Log::warning('generation.image_fetch_failed', [
                'event' => 'generation.image_fetch_failed',
                'generation_id' => $generation->getKey(),
                'provider_http_status' => $response->status(),
            ]);

            return null;
        }

        $mime = strtolower(trim(explode(';', (string) $response->header('Content-Type'))[0]));
        $mime = isset(self::EXTENSIONS[$mime]) ? $mime : 'image/png';

        return [
            'body' => $response->body(),
            'mime' => $mime,
            'filename' => $generation->reference.'.'.self::EXTENSIONS[$mime],
        ];
    }
}
