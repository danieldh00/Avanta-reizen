<?php

use App\Domains\Audit\PurgeAuditLogCommand;
use Illuminate\Support\Facades\Schedule;

// Retention of the audit log (24 months). The scheduler runs as its own container (ops/docker-compose.yml).
Schedule::command(PurgeAuditLogCommand::class)->dailyAt('03:30')->timezone('Europe/Amsterdam');
