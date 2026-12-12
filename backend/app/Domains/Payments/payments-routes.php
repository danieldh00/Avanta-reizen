<?php

use App\Domains\Payments\ExportPaymentsController;
use App\Domains\Payments\ListPaymentsController;
use App\Domains\Payments\RemoveChargeController;
use App\Domains\Payments\ShowPaymentsController;
use App\Domains\Payments\StoreChargeController;
use App\Domains\Payments\StorePaymentController;
use App\Domains\Persons\EnsureGlobalPermission;
use Illuminate\Support\Facades\Route;

// Payments: right "betalingen" for all trips (a trip leader never holds it). Money is only ever added: a payment is
// never changed, an amount is marked as removed.
Route::middleware(['auth:sanctum', 'can:betalingen', EnsureGlobalPermission::class.':betalingen', 'throttle:payments'])
    ->prefix('betalingen')
    ->name('payments.')
    ->group(function (): void {
        Route::get('/', ListPaymentsController::class)->name('index');
        // The path ends in .xlsx: the SPA's ExportButton only links to Excel files.
        Route::get('/overzicht.xlsx', ExportPaymentsController::class)->middleware('throttle:payments-export')->name('export');
        Route::get('/{booking}', ShowPaymentsController::class)->whereUuid('booking')->name('show');
        Route::post('/{booking}/betalingen', StorePaymentController::class)->whereUuid('booking')->name('store');
        Route::post('/{booking}/bedragen', StoreChargeController::class)->whereUuid('booking')->name('charge.store');
        Route::delete('/{booking}/bedragen/{charge}', RemoveChargeController::class)->whereUuid(['booking', 'charge'])->name('charge.remove');
    });
