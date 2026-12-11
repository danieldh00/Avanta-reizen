<?php

use App\Domains\Media\DeleteMediaController;
use App\Domains\Media\ListMediaController;
use App\Domains\Media\ListMediaCountriesController;
use App\Domains\Media\ShowMediaController;
use App\Domains\Media\UpdateMediaController;
use App\Domains\Media\UploadMediaController;
use Illuminate\Support\Facades\Route;

// Fotobibliotheek: only for the right "media" (roles Beheerder, Kantoor, Redacteur).
Route::middleware(['auth:sanctum', 'can:media'])->prefix('media')->group(function (): void {
    Route::middleware('throttle:media')->group(function (): void {
        Route::get('/', ListMediaController::class)->name('media.index');
        Route::get('/landen', ListMediaCountriesController::class)->name('media.countries');
        Route::get('/{media}', ShowMediaController::class)->whereUuid('media')->name('media.show');
        Route::patch('/{media}', UpdateMediaController::class)->whereUuid('media')->name('media.update');
        Route::delete('/{media}', DeleteMediaController::class)->whereUuid('media')->name('media.destroy');
    });
    Route::post('/', UploadMediaController::class)->middleware('throttle:media-upload')->name('media.store');
});
