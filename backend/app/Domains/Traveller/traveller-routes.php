<?php

use App\Domains\Traveller\RequireStepUp;
use App\Domains\Traveller\RequireTraveller;
use App\Domains\Traveller\TravellerAuthController;
use App\Domains\Traveller\TravellerCodeController;
use App\Domains\Traveller\TravellerExportController;
use App\Domains\Traveller\TravellerPasswordController;
use App\Domains\Traveller\TravellerTripsController;
use Illuminate\Support\Facades\Route;

// The traveller account (/api/reiziger): the guard `customer` reads the cookie `avanta_reiziger`; sensitive actions
// need the code by e-mail first. CSRF protection comes from the stateful API group (the screens fetch the csrf cookie).
Route::prefix('reiziger')->name('traveller.')->group(function (): void {
    Route::post('/registreren', [TravellerAuthController::class, 'register'])->middleware('throttle:traveller-register')->name('register');
    Route::post('/bevestigen', [TravellerAuthController::class, 'confirm'])->middleware('throttle:traveller-token')->name('confirm');
    Route::post('/inloggen', [TravellerAuthController::class, 'login'])->middleware('throttle:traveller-login')->name('login');
    Route::post('/wachtwoord-vergeten', [TravellerPasswordController::class, 'forgot'])->middleware('throttle:traveller-link')->name('forgot');
    Route::post('/wachtwoord-herstellen', [TravellerPasswordController::class, 'reset'])->middleware('throttle:traveller-token')->name('reset');

    Route::middleware([RequireTraveller::class, 'throttle:traveller'])->group(function (): void {
        Route::get('/ik', [TravellerAuthController::class, 'me'])->name('me');
        Route::post('/uitloggen', [TravellerAuthController::class, 'logout'])->name('logout');
        Route::get('/reizen', TravellerTripsController::class)->name('trips');
        Route::middleware('throttle:traveller-sensitive')->group(function (): void {
            Route::post('/code', [TravellerCodeController::class, 'send'])->name('code.send');
            Route::post('/code/controleren', [TravellerCodeController::class, 'verify'])->name('code.verify');
            Route::middleware(RequireStepUp::class)->group(function (): void {
                Route::put('/wachtwoord', [TravellerPasswordController::class, 'change'])->name('password.change');
                Route::get('/gegevens.xlsx', TravellerExportController::class)->name('export');
            });
        });
    });
});
