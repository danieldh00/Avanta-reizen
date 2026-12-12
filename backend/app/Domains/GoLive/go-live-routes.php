<?php

use App\Domains\GoLive\ShowGoLiveCheckController;
use Illuminate\Support\Facades\Route;

// Beheer > Livegang-controle (right systeem): read only.
Route::middleware(['auth:sanctum', 'can:systeem', 'throttle:settings'])
    ->get('/beheer/livegang', ShowGoLiveCheckController::class)
    ->name('golive.show');
