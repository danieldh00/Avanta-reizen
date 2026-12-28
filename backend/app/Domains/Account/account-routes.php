<?php

use App\Domains\Account\AccountController;
use App\Domains\Account\PasswordResetController;
use Illuminate\Support\Facades\Route;

// Forgotten password: public (the token in the mail is the proof), each with its own limit. Also while
// someone is logged in in the same browser: the link belongs to the account in the mail.
Route::prefix('auth')->name('account.')->group(function (): void {
    Route::post('/wachtwoord-vergeten', [PasswordResetController::class, 'requestLink'])
        ->middleware('throttle:password-forgot')->name('password.forgot');
    Route::post('/wachtwoord-herstellen', [PasswordResetController::class, 'reset'])
        ->middleware('throttle:password-reset')->name('password.reset');
});

// The logged-in user's own account; no right needed, every user has one.
Route::middleware(['auth:sanctum', 'throttle:account'])->prefix('account')->name('account.')->group(function (): void {
    Route::patch('/', [AccountController::class, 'update'])->name('update');
    Route::put('/wachtwoord', [AccountController::class, 'changePassword'])->name('password');
    Route::post('/overal-uitloggen', [AccountController::class, 'logoutEverywhere'])->name('logout-everywhere');
});
