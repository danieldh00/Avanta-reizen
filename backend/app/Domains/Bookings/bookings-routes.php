<?php

use App\Domains\Bookings\AddBookingNoteController;
use App\Domains\Bookings\ChangeBookingStatusController;
use App\Domains\Bookings\ListBookableTripsController;
use App\Domains\Bookings\ListBookingsController;
use App\Domains\Bookings\ListBookingTripsController;
use App\Domains\Bookings\PublicBookingController;
use App\Domains\Bookings\ShowBookingController;
use App\Domains\Bookings\StoreBookingController;
use App\Domains\Persons\EnsureGlobalPermission;
use App\Support\PublicForms\IgnoreHoneypot;
use Illuminate\Support\Facades\Route;

// Bookings: right "aanmeldingen"; a trip leader sees only the bookings of their own departures (BookingScope).
// Entering and changing need the right for all trips.
Route::middleware(['auth:sanctum', 'can:aanmeldingen', 'throttle:bookings'])
    ->prefix('aanmeldingen')
    ->name('bookings.')
    ->group(function (): void {
        Route::get('/', ListBookingsController::class)->name('index');
        Route::get('/vertrekken', ListBookingTripsController::class)->name('trip-options');
        Route::get('/{booking}', ShowBookingController::class)->whereUuid('booking')->name('show');

        Route::middleware(EnsureGlobalPermission::class.':aanmeldingen')->group(function (): void {
            Route::get('/reizen', ListBookableTripsController::class)->name('trips');
            Route::post('/', StoreBookingController::class)->name('store');
            Route::post('/{booking}/status', ChangeBookingStatusController::class)->whereUuid('booking')->name('status');
            Route::post('/{booking}/notities', AddBookingNoteController::class)->whereUuid('booking')->name('note');
        });
    });

// The public booking form (posted by the server-rendered site): no login, a limit per visitor and overall, the
// honeypot before anything else, the captcha as the last check in the controller.
Route::post('public/aanmelden', PublicBookingController::class)
    ->middleware(['throttle:public-booking', IgnoreHoneypot::class])
    ->name('public.bookings.store');
