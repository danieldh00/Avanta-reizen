<?php

use App\Domains\Pages\BlockCatalogController;
use App\Domains\Pages\PagesController;
use Illuminate\Support\Facades\Route;

// Pages of the site and the block catalog of the editor: right "content".
Route::middleware(['auth:sanctum', 'can:content', 'throttle:pages'])->group(function (): void {
    Route::get('/blokken', BlockCatalogController::class)->name('blocks.catalog');
    Route::prefix('paginas')->controller(PagesController::class)->group(function (): void {
        Route::get('/', 'index')->name('pages.index');
        Route::post('/', 'store')->name('pages.store');
        Route::get('/{page}', 'show')->whereUuid('page')->name('pages.show');
        Route::delete('/{page}', 'destroy')->whereUuid('page')->name('pages.destroy');
        Route::put('/{page}/concept', 'saveDraft')->whereUuid('page')->name('pages.draft');
        Route::delete('/{page}/concept', 'discardDraft')->whereUuid('page')->name('pages.draft.discard');
        Route::post('/{page}/publiceren', 'publish')->whereUuid('page')->name('pages.publish');
        Route::post('/{page}/versies/{revision}/terugzetten', 'restore')->whereUuid(['page', 'revision'])->name('pages.restore');
        Route::patch('/{page}/adres', 'move')->whereUuid('page')->name('pages.move');
        Route::patch('/{page}/online', 'setOnline')->whereUuid('page')->name('pages.online');
    });
});
