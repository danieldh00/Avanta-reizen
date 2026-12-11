<?php

use App\Domains\Identity\CurrentUserController;
use Illuminate\Support\Facades\Route;

// Logging in and out are Fortify's routes under /api/auth (config/fortify.php); this file has the rest.
Route::middleware(['auth:sanctum', 'throttle:identity'])->group(function (): void {
    Route::get('/user', CurrentUserController::class)->name('identity.user');
});
