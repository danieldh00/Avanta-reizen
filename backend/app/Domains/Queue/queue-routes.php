<?php

use App\Domains\Queue\QueueController;
use Illuminate\Support\Facades\Route;

// Beheer > Wachtrij: waiting and failed jobs, only for the right "systeem".
Route::middleware(['auth:sanctum', 'throttle:queue', 'can:systeem'])
    ->prefix('wachtrij')
    ->group(function (): void {
        Route::get('/', [QueueController::class, 'index'])->name('queue.index');
        Route::post('/mislukt/{id}/opnieuw', [QueueController::class, 'retry'])->whereUuid('id')->name('queue.retry');
        Route::delete('/mislukt/{id}', [QueueController::class, 'forget'])->whereUuid('id')->name('queue.forget');
    });
