<?php

declare(strict_types=1);

namespace App\Domain\Generation\Controllers;

use App\Domain\Billing\Exceptions\InsufficientCreditException;
use App\Domain\Generation\Data\GenerationInput;
use App\Domain\Generation\Requests\StoreGenerationRequest;
use App\Domain\Generation\Services\GenerationImageService;
use App\Domain\Generation\Services\GenerationService;
use App\Domain\Pixelforge\Exceptions\PricingUnavailableException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

final class GenerationController
{
    public function __construct(
        private readonly GenerationService $generations,
        private readonly GenerationImageService $images,
    ) {}

    public function download(Request $request, int $generation): HttpResponse|RedirectResponse
    {
        $record = $this->generations->findForUser($request->user()->getKey(), $generation);

        if ($record === null || ! $this->images->isDownloadable($record)) {
            abort(404);
        }

        if ($this->images->isExpired($record)) {
            Inertia::flash('error', 'This image has expired and can no longer be downloaded.');

            return redirect()->route('studio.index');
        }

        $image = $this->images->fetch($record);

        if ($image === null) {
            Inertia::flash('error', 'We could not fetch this image from Pixelforge. It may have expired.');

            return redirect()->route('studio.index');
        }

        return response($image['body'], 200, [
            'Content-Type' => $image['mime'],
            'Content-Disposition' => 'attachment; filename="'.$image['filename'].'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function store(StoreGenerationRequest $request): RedirectResponse
    {
        $user = $request->user();

        try {
            $this->generations->request($user, GenerationInput::fromArray($request->validated()));
        } catch (InsufficientCreditException $exception) {
            throw ValidationException::withMessages([
                'credits' => 'Not enough credit for this generation. Buy credits and try again.',
            ]);
        } catch (PricingUnavailableException) {
            throw ValidationException::withMessages([
                'prompt' => 'Pricing is temporarily unavailable, so we cannot price this generation safely. Try again shortly.',
            ]);
        }

        Inertia::flash('success', 'Generation queued. We will update its status as soon as Pixelforge responds.');

        return redirect()->route('studio.index');
    }
}
