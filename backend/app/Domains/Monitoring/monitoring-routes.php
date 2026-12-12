<?php

use App\Domains\Monitoring\LogBookController;
use App\Domains\Monitoring\SystemController;
use Illuminate\Support\Facades\Route;

// Beheer > Systeem and Beheer > Logboek, only for the right "systeem".
Route::middleware(['auth:sanctum', 'throttle:monitoring', 'can:systeem'])->group(function (): void {
    Route::get('/systeem', [SystemController::class, 'show'])->name('system.show');
    Route::post('/systeem/bewaking', [SystemController::class, 'check'])->middleware('throttle:monitoring-run')->name('system.check');
    Route::get('/logboek', LogBookController::class)->name('logbook.index');
});
