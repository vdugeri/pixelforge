<?php

declare(strict_types=1);

namespace App\Domain\Generation\Controllers;

use App\Domain\Billing\Services\BillingService;
use App\Domain\Generation\Resources\GenerationResource;
use App\Domain\Generation\Services\GenerationService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Studio: composer and generation gallery on one page.
 */
final class StudioController
{
    public function __construct(
        private readonly GenerationService $generations,
        private readonly BillingService $billing,
    ) {}

    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $paginator = $this->generations->listForUser(
            $user->getKey(),
            (int) config('generation.studio_per_page', 24),
        );

        return Inertia::render('Studio/Index', [
            'generations' => GenerationResource::collection($paginator),
            'hasActiveGenerations' => $this->generations->hasActiveForUser($user->getKey()),
            'options' => [
                'sizes' => config('generation.sizes'),
                'qualities' => config('generation.qualities'),
                'default_size' => config('generation.default_size'),
                'default_quality' => config('generation.default_quality'),
                'prompt_max_length' => (int) config('generation.prompt_max_length'),
                'max_reference_images' => (int) config('generation.max_reference_images'),
                'markup_percent' => (int) config('pixelforge.markup_percent'),
            ],
            'balance' => [
                'balance_nano_usd' => $this->billing->balance($user)->value,
                'available_nano_usd' => $this->billing->available($user)->value,
            ],
        ]);
    }
}
