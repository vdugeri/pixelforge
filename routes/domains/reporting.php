<?php

use App\Domain\Reporting\Controllers\AdminReportController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'admin'])->prefix('admin')->group(function (): void {
    Route::get('/report', [AdminReportController::class, 'index'])->name('admin.report.index');
    Route::post('/report/refresh', [AdminReportController::class, 'refresh'])
        ->middleware('throttle:6,1')
        ->name('admin.report.refresh');
});
