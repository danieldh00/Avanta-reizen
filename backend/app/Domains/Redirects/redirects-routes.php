<?php

use App\Domains\Redirects\RedirectsController;
use Illuminate\Support\Facades\Route;

// Redirects and the 404 log of the public site: only for the right "content" (Beheerder, Kantoor, Redacteur).
Route::middleware(['auth:sanctum', 'can:content', 'throttle:content'])->controller(RedirectsController::class)->group(function (): void {
    Route::get('/doorverwijzingen', 'index')->name('redirects.index');
    Route::post('/doorverwijzingen', 'store')->name('redirects.store');
    Route::get('/doorverwijzingen/{redirect}', 'show')->whereUuid('redirect')->name('redirects.show');
    Route::patch('/doorverwijzingen/{redirect}', 'update')->whereUuid('redirect')->name('redirects.update');
    Route::delete('/doorverwijzingen/{redirect}', 'destroy')->whereUuid('redirect')->name('redirects.destroy');
    Route::get('/niet-gevonden', 'notFound')->name('not-found.index');
    Route::delete('/niet-gevonden/{entry}', 'forget')->whereUuid('entry')->name('not-found.destroy');
});
