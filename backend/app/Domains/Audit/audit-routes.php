<?php

use App\Domains\Audit\AuditLogChoicesController;
use App\Domains\Audit\ExportAuditLogController;
use App\Domains\Audit\ListAuditLogController;
use Illuminate\Support\Facades\Route;

// Audit log: read-only, only with the right `gebruikers` (the same right as the audit log of the old CRM).
Route::middleware(['auth:sanctum', 'can:gebruikers'])->group(function (): void {
    Route::middleware('throttle:audit')->group(function (): void {
        Route::get('/auditlog', ListAuditLogController::class)->name('audit.index');
        Route::get('/auditlog/keuzes', AuditLogChoicesController::class)->name('audit.choices');
    });
    // The path ends in .xlsx: the SPA's ExportButton only links to Excel files.
    Route::get('/auditlog.xlsx', ExportAuditLogController::class)->middleware('throttle:audit-export')->name('audit.export');
});
