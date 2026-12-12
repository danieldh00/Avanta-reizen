<?php

use App\Domains\System\ClientErrorController;
use App\Domains\System\StatusController;
use Illuminate\Support\Facades\Route;

// Public on purpose: the SPA reads the name and version before anyone has logged in.
Route::middleware('throttle:system')->group(function (): void {
    Route::get('/status', StatusController::class)->name('system.status');
});

// Errors the SPA did not catch; only for logged-in users, so the log cannot be flooded anonymously.
Route::middleware(['auth:sanctum', 'throttle:client-errors'])->group(function (): void {
    Route::post('/client-errors', ClientErrorController::class)->name('system.client-errors');
});
