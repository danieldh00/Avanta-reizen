<?php

use App\Domains\Audit\PurgeAuditLogCommand;
use App\Domains\System\PruneCacheCommand;
use Illuminate\Support\Facades\Schedule;

// Retention of the audit log (24 months). The scheduler runs as its own container (ops/docker-compose.yml).
Schedule::command(PurgeAuditLogCommand::class)->dailyAt('03:30')->timezone('Europe/Amsterdam');

// Expired rows of the database cache: the store itself only removes a row when its key is asked for again.
Schedule::command(PruneCacheCommand::class)->hourly()->withoutOverlapping(60);
