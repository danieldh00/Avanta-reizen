<?php

use App\Domains\Search\SearchController;
use Illuminate\Support\Facades\Route;

// Search over the CRM: any logged-in user; the sources a user may search follow their rights (SearchSources).
Route::middleware(['auth:sanctum', 'throttle:search'])->get('zoeken', SearchController::class)->name('search');
