<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Controllers;

use App\Domain\Pixelforge\Exceptions\PixelforgeException;
use App\Domain\Reporting\Requests\ReportRequest;
use App\Domain\Reporting\Services\ProviderUsageSyncService;
use App\Domain\Reporting\Services\ReportService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class AdminReportController
{
    public function __construct(
        private readonly ReportService $reports,
        private readonly ProviderUsageSyncService $usageSync,
    ) {}

    public function index(ReportRequest $request): Response
    {
        $to = $request->filled('to')
            ? CarbonImmutable::parse((string) $request->string('to'))->utc()->startOfDay()
            : CarbonImmutable::now()->utc()->startOfDay();

        $from = $request->filled('from')
            ? CarbonImmutable::parse((string) $request->string('from'))->utc()->startOfDay()
            : $to->subDays(29);

        if ($from->greaterThan($to)) {
            [$from, $to] = [$to, $from];
        }

        return Inertia::render('Admin/Report', [
            'report' => $this->reports->build($from, $to),
            'range' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
            ],
        ]);
    }

    public function refresh(): RedirectResponse
    {
        try {
            $this->usageSync->sync(now()->subDays(30)->startOfDay(), now());

            Inertia::flash('success', 'Provider usage refreshed from Pixelforge.');
        } catch (PixelforgeException $exception) {
            Inertia::flash('error', 'Could not refresh provider usage: '.($exception->providerCode ?? 'provider error'));
        }

        return redirect()->back();
    }
}
