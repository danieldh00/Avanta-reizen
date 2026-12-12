<?php

use App\Domains\ParticipantLists\DownloadParticipantListController;
use App\Domains\ParticipantLists\ListParticipantListsController;
use Illuminate\Support\Facades\Route;

// Participant lists: right "export.deelnemers"; a trip leader only gets their own departures (ParticipantListAccess).
Route::middleware(['auth:sanctum', 'can:export.deelnemers'])
    ->prefix('deelnemerslijsten')
    ->name('participant-lists.')
    ->group(function (): void {
        Route::get('/', ListParticipantListsController::class)->middleware('throttle:participant-lists')->name('index');
        Route::get('/{trip}.xlsx', DownloadParticipantListController::class)
            ->whereUuid('trip')->middleware('throttle:participant-list-export')->name('download');
    });
