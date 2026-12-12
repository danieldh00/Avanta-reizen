<?php

use App\Domains\Infobrief\ExportInfobriefController;
use App\Domains\Infobrief\InfobriefActionsController;
use App\Domains\Infobrief\InfobriefController;
use Illuminate\Support\Facades\Route;

// Infobrief: right "infobrief" (office and administrators).
Route::middleware(['auth:sanctum', 'can:infobrief'])
    ->prefix('infobrieven')
    ->name('infobrief.')
    ->group(function (): void {
        Route::middleware('throttle:infobrief')->group(function (): void {
            Route::get('/', [InfobriefController::class, 'index'])->name('index');
            Route::get('/reizen', [InfobriefController::class, 'trips'])->name('trips');
            Route::post('/', [InfobriefController::class, 'store'])->name('store');
            Route::get('/{infobrief}', [InfobriefController::class, 'show'])->whereUuid('infobrief')->name('show');
            Route::patch('/{infobrief}', [InfobriefController::class, 'update'])->whereUuid('infobrief')->name('update');
            Route::delete('/{infobrief}', [InfobriefController::class, 'destroy'])->whereUuid('infobrief')->name('destroy');
            Route::get('/{infobrief}/voorbeeld', [InfobriefActionsController::class, 'preview'])->whereUuid('infobrief')->name('preview');
            Route::post('/{infobrief}/opnieuw', [InfobriefActionsController::class, 'retry'])->whereUuid('infobrief')->name('retry');
        });
        Route::middleware('throttle:infobrief-mail')->group(function (): void {
            Route::post('/{infobrief}/testmail', [InfobriefActionsController::class, 'test'])->whereUuid('infobrief')->name('test');
            Route::post('/{infobrief}/verzenden', [InfobriefActionsController::class, 'send'])->whereUuid('infobrief')->name('send');
        });
        Route::get('/{infobrief}.xlsx', ExportInfobriefController::class)->whereUuid('infobrief')
            ->middleware('throttle:infobrief-export')->name('export');
    });
