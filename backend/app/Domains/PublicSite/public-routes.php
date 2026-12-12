<?php

use App\Domains\PublicSite\PublicTripsController;
use Illuminate\Support\Facades\Route;

// Public read API for the public site: open (no session), limit "public" per address, only published content.
Route::middleware(['throttle:public'])->prefix('public')->controller(PublicTripsController::class)->group(function (): void {
    $slug = '[a-z0-9]+(-[a-z0-9]+)*';
    Route::get('/reizen', 'index')->name('public.trips');
    Route::get('/reizen/kenmerken', 'facets')->name('public.trips.facets');
    Route::get('/reizen/oud/{legacyId}', 'legacy')->where('legacyId', '[0-9]{1,9}')->name('public.trips.legacy');
    Route::get('/reizen/{slug}', 'show')->where('slug', $slug)->name('public.trips.show');
    Route::get('/reistypes', 'categories')->name('public.categories');
    Route::get('/reistypes/{slug}', 'category')->where('slug', $slug)->name('public.categories.show');
    Route::get('/reisleiders', 'guides')->name('public.guides');
    Route::get('/reisleiders/{reference}', 'guide')->where('reference', $slug)->name('public.guides.show');
});
