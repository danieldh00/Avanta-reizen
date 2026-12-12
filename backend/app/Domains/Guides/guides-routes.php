<?php

use App\Domains\Guides\DeleteGuideController;
use App\Domains\Guides\ListGuidesController;
use App\Domains\Guides\SetGuideGalleryController;
use App\Domains\Guides\SetGuidePhotoController;
use App\Domains\Guides\ShowGuideController;
use App\Domains\Guides\StoreGuideController;
use App\Domains\Guides\UpdateGuideController;
use Illuminate\Support\Facades\Route;

// Reisleiders: only for the right "reizen" (roles Beheerder and Kantoor), as in the current CRM.
Route::middleware(['auth:sanctum', 'can:reizen', 'throttle:guides'])->prefix('reisleiders')->group(function (): void {
    Route::get('/', ListGuidesController::class)->name('guides.index');
    Route::post('/', StoreGuideController::class)->name('guides.store');
    Route::get('/{guide}', ShowGuideController::class)->whereUuid('guide')->name('guides.show');
    Route::patch('/{guide}', UpdateGuideController::class)->whereUuid('guide')->name('guides.update');
    Route::delete('/{guide}', DeleteGuideController::class)->whereUuid('guide')->name('guides.destroy');
    Route::put('/{guide}/foto/{kind}', SetGuidePhotoController::class)->whereUuid('guide')->whereIn('kind', ['portret', 'kopfoto'])
        ->name('guides.photo');
    Route::put('/{guide}/galerij', SetGuideGalleryController::class)->whereUuid('guide')->name('guides.gallery');
});
