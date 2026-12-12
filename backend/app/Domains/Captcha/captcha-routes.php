<?php

use App\Domains\Captcha\CaptchaStatusController;
use App\Domains\Captcha\CheckCaptchaSecretController;
use Illuminate\Support\Facades\Route;

// Beheer > Instellingen > Toegang en beveiliging > Captcha: status and the check of the stored secret (right systeem).
Route::middleware(['auth:sanctum', 'can:systeem'])->prefix('beheer/captcha')->group(function (): void {
    Route::get('/', CaptchaStatusController::class)->middleware('throttle:settings')->name('captcha.status');
    Route::post('/controleren', CheckCaptchaSecretController::class)->middleware('throttle:captcha-check')->name('captcha.check');
});
