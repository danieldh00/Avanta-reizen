<?php

use App\Domains\Payments\ExportPaymentsController;
use App\Domains\Payments\ListPaymentsController;
use App\Domains\Payments\ListPaymentTripsController;
use App\Domains\Payments\MollieWebhookController;
use App\Domains\Payments\OnlinePaymentStatusController;
use App\Domains\Payments\RemoveChargeController;
use App\Domains\Payments\SendPaymentReminderController;
use App\Domains\Payments\ShowPaymentsController;
use App\Domains\Payments\ShowPayPageController;
use App\Domains\Payments\StartOnlinePaymentController;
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
        Route::get('/vertrekken', ListPaymentTripsController::class)->name('trip-options');
        Route::get('/{booking}', ShowPaymentsController::class)->whereUuid('booking')->name('show');
        Route::post('/{booking}/betalingen', StorePaymentController::class)->whereUuid('booking')->name('store');
        Route::post('/{booking}/bedragen', StoreChargeController::class)->whereUuid('booking')->name('charge.store');
        Route::post('/{booking}/herinnering', SendPaymentReminderController::class)->whereUuid('booking')->middleware('throttle:payments-remind')->name('reminder.send');
        Route::delete('/{booking}/bedragen/{charge}', RemoveChargeController::class)->whereUuid(['booking', 'charge'])->name('charge.remove');
    });

// Paying online (2.B7), public: the payment link is the key (an HMAC of the booking id), so there is no login. A limit
// per visitor on every route; the webhook first, so {link} never catches it.
Route::prefix('public/betalen')->name('public.pay.')->group(function (): void {
    Route::post('/webhook', MollieWebhookController::class)->middleware('throttle:public-pay-hook')->name('webhook');
    Route::middleware('throttle:public-pay')->group(function (): void {
        Route::get('/{link}', ShowPayPageController::class)->name('show');
        Route::post('/{link}/start', StartOnlinePaymentController::class)->name('start');
        Route::get('/{link}/status', OnlinePaymentStatusController::class)->name('status');
    });
});
