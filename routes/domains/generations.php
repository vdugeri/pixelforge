<?php

use App\Domain\Generation\Controllers\EstimateController;
use App\Domain\Generation\Controllers\GenerationController;
use App\Domain\Generation\Controllers\StudioController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function (): void {
    Route::get('/studio', StudioController::class)->name('studio.index');
    Route::get('/generations', [GenerationController::class, 'index'])->name('generations.index');
    Route::get('/generations/create', [GenerationController::class, 'create'])->name('generations.create');
    Route::post('/generations', [GenerationController::class, 'store'])
        ->middleware('throttle:generations')
        ->name('generations.store');
    Route::get('/generations/{generation}/download', [GenerationController::class, 'download'])
        ->whereNumber('generation')
        ->middleware('throttle:30,1')
        ->name('generations.download');
    Route::post('/generations/estimate', EstimateController::class)
        ->middleware('throttle:estimates')
        ->name('generations.estimate');
});
