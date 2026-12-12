<?php

use App\Domains\Contact\DeleteMessageController;
use App\Domains\Contact\HandleMessageController;
use App\Domains\Contact\ListMessagesController;
use App\Domains\Contact\PublicContactController;
use App\Domains\Contact\ReopenMessageController;
use App\Domains\Contact\ShowMessageController;
use App\Support\PublicForms\IgnoreHoneypot;
use Illuminate\Support\Facades\Route;

// Messages from the contact form in the CRM: right "berichten" (office; no trip leader).
Route::middleware(['auth:sanctum', 'can:berichten', 'throttle:messages'])
    ->prefix('berichten')
    ->name('messages.')
    ->group(function (): void {
        Route::get('/', ListMessagesController::class)->name('index');
        Route::get('/{message}', ShowMessageController::class)->whereUuid('message')->name('show');
        Route::post('/{message}/afhandelen', HandleMessageController::class)->whereUuid('message')->name('handle');
        Route::post('/{message}/heropenen', ReopenMessageController::class)->whereUuid('message')->name('reopen');
        Route::delete('/{message}', DeleteMessageController::class)->whereUuid('message')->name('delete');
    });

// The public contact form (posted by the server-rendered site): no login, a limit per visitor and overall, the
// honeypot before anything else, the captcha as the last check in the controller.
Route::post('public/contact', PublicContactController::class)
    ->middleware(['throttle:public-contact', IgnoreHoneypot::class])
    ->name('public.contact.store');
