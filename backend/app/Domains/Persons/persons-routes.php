<?php

use App\Domains\Persons\EnsureGlobalPermission;
use App\Domains\Persons\ErasePersonController;
use App\Domains\Persons\ExportPersonController;
use App\Domains\Persons\ListPersonsController;
use App\Domains\Persons\MarkNotDuplicateController;
use App\Domains\Persons\MergePersonsController;
use App\Domains\Persons\PersonBlock;
use App\Domains\Persons\RecordConsentController;
use App\Domains\Persons\RevealPersonBlockController;
use App\Domains\Persons\ShowMergeController;
use App\Domains\Persons\ShowPersonController;
use App\Domains\Persons\UpdatePersonBlockController;
use App\Domains\Persons\UpdatePersonController;
use App\Domains\Persons\WithdrawConsentController;
use Illuminate\Support\Facades\Route;

// Participants: right "deelnemers" for all persons (a trip leader gets 403 until their own departures exist).
// Changing and merging need "deelnemers.wijzigen"; a sealed block also needs its own right (checked in the controller).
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
            Route::post('/{person}/toestemmingen', RecordConsentController::class)->whereUuid('person')->name('consent');
            Route::post('/{person}/toestemmingen/{consent}/intrekken', WithdrawConsentController::class)
                ->whereUuid(['person', 'consent'])->name('withdraw');
            Route::get('/{person}/samenvoegen', ShowMergeController::class)->whereUuid('person')->name('merge.show');
            Route::post('/{person}/samenvoegen', MergePersonsController::class)->whereUuid('person')->name('merge');
            Route::post('/{person}/niet-dubbel', MarkNotDuplicateController::class)->whereUuid('person')->name('not-duplicate');
        });

        // Requests under the GDPR (inspection, erasure): right avg on top of deelnemers.
        Route::middleware(EnsureGlobalPermission::class.':avg')->group(function (): void {
            Route::get('/{person}/inzage.xlsx', ExportPersonController::class)
                ->whereUuid('person')->middleware('throttle:persons-inspection')->name('inspection');
            Route::post('/{person}/wissen', ErasePersonController::class)->whereUuid('person')->name('erase');
        });
    });
