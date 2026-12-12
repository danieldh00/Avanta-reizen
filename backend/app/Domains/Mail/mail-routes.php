<?php

use App\Domains\Mail\SendTestMailController;
use Illuminate\Support\Facades\Route;

// Instellingen > E-mail: the test mail, only for the right "systeem".
Route::middleware(['auth:sanctum', 'throttle:mail-test', 'can:systeem'])
    ->prefix('e-mail')
    ->group(function (): void {
        Route::post('/testmail', SendTestMailController::class)->name('mail.test');
    });
