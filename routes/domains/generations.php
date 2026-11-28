<?php

use App\Domain\Generation\Controllers\EstimateController;
use App\Domain\Generation\Controllers\GenerationController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function (): void {
    Route::get('/generations', [GenerationController::class, 'index'])->name('generations.index');
    Route::get('/generations/create', [GenerationController::class, 'create'])->name('generations.create');
    Route::post('/generations', [GenerationController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('generations.store');
    Route::post('/generations/estimate', EstimateController::class)
        ->middleware('throttle:60,1')
        ->name('generations.estimate');
});
