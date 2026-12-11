<?php

use App\Domains\Trips\DeleteCategoryController;
use App\Domains\Trips\ListCategoriesController;
use App\Domains\Trips\MergeCategoryController;
use App\Domains\Trips\SetCategoryImageController;
use App\Domains\Trips\ShowCategoryController;
use App\Domains\Trips\StoreCategoryController;
use App\Domains\Trips\UpdateCategoryController;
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
