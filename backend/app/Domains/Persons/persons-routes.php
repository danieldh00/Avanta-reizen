<?php

use App\Domains\Persons\EnsureGlobalPermission;
use App\Domains\Persons\ListPersonsController;
use App\Domains\Persons\PersonBlock;
use App\Domains\Persons\RevealPersonBlockController;
use App\Domains\Persons\ShowPersonController;
use App\Domains\Persons\UpdatePersonBlockController;
use App\Domains\Persons\UpdatePersonController;
use App\Domains\Persons\WithdrawConsentController;
use Illuminate\Support\Facades\Route;

// Participants: right "deelnemers" for all persons (a trip leader gets 403 until their own departures exist).
// Changing needs "deelnemers.wijzigen"; a sealed block also needs its own right (checked in the controller).
Route::middleware(['auth:sanctum', 'can:deelnemers', EnsureGlobalPermission::class.':deelnemers', 'throttle:persons'])
    ->prefix('deelnemers')
    ->name('persons.')
    ->group(function (): void {
        Route::get('/', ListPersonsController::class)->name('index');
        Route::get('/{person}', ShowPersonController::class)->whereUuid('person')->name('show');
        Route::post('/{person}/blokken/{block}/inzien', RevealPersonBlockController::class)
            ->whereUuid('person')->where('block', PersonBlock::slugPattern())->middleware('throttle:persons-reveal')->name('reveal');

        Route::middleware(EnsureGlobalPermission::class.':deelnemers.wijzigen')->group(function (): void {
            Route::patch('/{person}', UpdatePersonController::class)->whereUuid('person')->name('update');
            Route::put('/{person}/blokken/{block}', UpdatePersonBlockController::class)
                ->whereUuid('person')->where('block', PersonBlock::slugPattern())->name('block');
            Route::post('/{person}/toestemmingen/{consent}/intrekken', WithdrawConsentController::class)
                ->whereUuid(['person', 'consent'])->name('withdraw');
        });
    });
