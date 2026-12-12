<?php

use App\Domains\HostTasks\HostTaskList;
use App\Domains\HostTasks\MarkHostTaskController;
use App\Domains\HostTasks\ShowHostTasksController;
use Illuminate\Support\Facades\Route;

// Beheer > Servertaken (right systeem).
Route::middleware(['auth:sanctum', 'can:systeem'])->prefix('beheer/servertaken')->group(function (): void {
    Route::get('/', ShowHostTasksController::class)->middleware('throttle:settings')->name('host-tasks.index');
    Route::patch('/{id}', MarkHostTaskController::class)
        ->where('id', trim(HostTaskList::TASK_ID, '/^$'))
        ->middleware('throttle:host-tasks')
        ->name('host-tasks.mark');
});
