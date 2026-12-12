<?php

use App\Domains\Dashboard\OverviewController;
use Illuminate\Support\Facades\Route;

// The overview of the CRM: any logged-in user; each part checks its own right in the controller.
Route::middleware(['auth:sanctum', 'throttle:overview'])->get('overzicht', OverviewController::class)->name('overview');
