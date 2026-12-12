<?php

use App\Domains\Trips\CopyTripController;
use App\Domains\Trips\DeleteCategoryController;
use App\Domains\Trips\DeleteTripController;
use App\Domains\Trips\ListCategoriesController;
use App\Domains\Trips\ListTripsController;
use App\Domains\Trips\MergeCategoryController;
use App\Domains\Trips\SetCategoryImageController;
use App\Domains\Trips\SetTripGalleryController;
use App\Domains\Trips\SetTripPhotoController;
use App\Domains\Trips\ShowCategoryController;
use App\Domains\Trips\ShowTripController;
use App\Domains\Trips\StoreCategoryController;
use App\Domains\Trips\StoreTripController;
use App\Domains\Trips\UpdateCategoryController;
use App\Domains\Trips\UpdateTripController;
use Illuminate\Support\Facades\Route;

// Reistypes en landen: only for the right "reizen" (roles Beheerder and Kantoor).
Route::middleware(['auth:sanctum', 'can:reizen', 'throttle:trips'])->prefix('reistypes-en-landen')->group(function (): void {
    Route::get('/', ListCategoriesController::class)->name('trip-categories.index');
    Route::post('/', StoreCategoryController::class)->name('trip-categories.store');
    Route::get('/{category}', ShowCategoryController::class)->whereUuid('category')->name('trip-categories.show');
    Route::patch('/{category}', UpdateCategoryController::class)->whereUuid('category')->name('trip-categories.update');
    Route::delete('/{category}', DeleteCategoryController::class)->whereUuid('category')->name('trip-categories.destroy');
    Route::put('/{category}/foto', SetCategoryImageController::class)->whereUuid('category')->name('trip-categories.image');
    Route::post('/{category}/samenvoegen', MergeCategoryController::class)->whereUuid('category')->name('trip-categories.merge');
});

// Reizen: one row per departure, same right "reizen".
Route::middleware(['auth:sanctum', 'can:reizen', 'throttle:trips'])->prefix('reizen')->group(function (): void {
    Route::get('/', ListTripsController::class)->name('trips.index');
    Route::post('/', StoreTripController::class)->name('trips.store');
    Route::get('/{trip}', ShowTripController::class)->whereUuid('trip')->name('trips.show');
    Route::patch('/{trip}', UpdateTripController::class)->whereUuid('trip')->name('trips.update');
    Route::delete('/{trip}', DeleteTripController::class)->whereUuid('trip')->name('trips.destroy');
    Route::put('/{trip}/foto/{kind}', SetTripPhotoController::class)->whereUuid('trip')->whereIn('kind', ['kop', 'kaart'])->name('trips.photo');
    Route::put('/{trip}/galerij', SetTripGalleryController::class)->whereUuid('trip')->name('trips.gallery');
    Route::post('/{trip}/kopieren', CopyTripController::class)->whereUuid('trip')->name('trips.copy');
});
