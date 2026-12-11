<?php

use App\Domains\System\StatusController;
use Illuminate\Support\Facades\Route;

// Public on purpose: the SPA reads the name and version before anyone has logged in.
Route::middleware('throttle:system')->group(function (): void {
    Route::get('/status', StatusController::class)->name('system.status');
});
