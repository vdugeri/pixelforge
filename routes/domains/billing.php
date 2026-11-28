<?php

use App\Domain\Billing\Controllers\CreditsController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function (): void {
    Route::get('/credits', [CreditsController::class, 'index'])->name('credits.index');
    Route::post('/credits/purchase', [CreditsController::class, 'purchase'])
        ->middleware('throttle:10,1')
        ->name('credits.purchase');
});
