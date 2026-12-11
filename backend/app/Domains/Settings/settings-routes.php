<?php

use App\Domains\Settings\ListSettingGroupsController;
use App\Domains\Settings\ShowSettingSectionController;
use App\Domains\Settings\UpdateSettingSectionController;
use Illuminate\Support\Facades\Route;

// Beheer > Instellingen: only for the right "systeem".
// Group and section are slugs from SettingsRegistry; an unknown one answers 404.
Route::middleware(['auth:sanctum', 'throttle:settings', 'can:systeem'])
    ->prefix('instellingen')
    ->group(function (): void {
        $slugs = ['group' => '[a-z0-9-]{1,40}', 'section' => '[a-z0-9-]{1,40}'];
        Route::get('/', ListSettingGroupsController::class)->name('settings.groups');
        Route::get('/{group}/{section}', ShowSettingSectionController::class)->where($slugs)->name('settings.section');
        Route::patch('/{group}/{section}', UpdateSettingSectionController::class)->where($slugs)->name('settings.update');
    });
