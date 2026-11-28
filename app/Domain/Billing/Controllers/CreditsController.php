<?php

declare(strict_types=1);

namespace App\Domain\Billing\Controllers;

use App\Domain\Billing\Models\LedgerEntry;
use App\Domain\Billing\Requests\PurchaseCreditsRequest;
use App\Domain\Billing\Services\BillingService;
use App\Domain\Billing\ValueObjects\NanoUsd;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class CreditsController
{
    public function __construct(private readonly BillingService $billing) {}

    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Billing/Credits', [
            'balance' => [
                'balance_nano_usd' => $this->billing->balance($user)->value,
                'available_nano_usd' => $this->billing->available($user)->value,
            ],
            'presets' => config('billing.purchase_presets_nano_usd'),
            'entries' => $this->billing->entries($user, 50)
                ->map(static fn (LedgerEntry $entry): array => [
                    'id' => $entry->getKey(),
                    'type' => $entry->type->value,
                    'amount_nano_usd' => $entry->amount_nano_usd,
                    'description' => $entry->description,
                    'created_at' => $entry->created_at?->toIso8601String(),
                ])
                ->values(),
        ]);
    }

    public function purchase(PurchaseCreditsRequest $request): RedirectResponse
    {
        $this->billing->purchase(
            $request->user(),
            NanoUsd::fromNano((int) $request->validated('amount_nano_usd')),
        );

        Inertia::flash('success', 'Demo credits added to your balance.');

        return redirect()->route('credits.index');
    }
}
