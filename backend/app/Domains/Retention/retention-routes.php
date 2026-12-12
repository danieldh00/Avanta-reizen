<?php

use App\Domains\Retention\RetentionController;
use Illuminate\Support\Facades\Route;

// Instellingen > Bewaartermijnen: preview, rounds and "Nu opschonen", only for the right "systeem".
Route::middleware(['auth:sanctum', 'throttle:retention', 'can:systeem'])
    ->prefix('bewaartermijnen')
    ->group(function (): void {
        Route::get('/', [RetentionController::class, 'show'])->name('retention.show');
        Route::post('/opschonen', [RetentionController::class, 'run'])->middleware('throttle:retention-run')->name('retention.run');
    });
