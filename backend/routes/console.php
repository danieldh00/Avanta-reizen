<?php

use App\Domains\Audit\PurgeAuditLogCommand;
use Illuminate\Support\Facades\Schedule;

// Retention of the audit log (24 months). Runs once the scheduler runs in the containers (ops/).
Schedule::command(PurgeAuditLogCommand::class)->dailyAt('03:30')->timezone('Europe/Amsterdam');
