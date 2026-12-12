<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The log book (app_logs: warnings and errors of the app, without personal data; kept 30 days by default) and the
 * incidents of the monitoring (monitor_incidents: at most one open incident per check, enforced by a partial unique
 * index).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->timestampTz('logged_at')->useCurrent()->index();
            $table->text('level');
            $table->text('message');
            $table->text('exception')->nullable();
            $table->text('location')->nullable();
            $table->index(['level', 'logged_at']);
        });
        DB::statement("ALTER TABLE app_logs ADD CONSTRAINT app_logs_level_known CHECK (level IN ('warning', 'error', 'critical', 'alert', 'emergency'))");

        Schema::create('monitor_incidents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->text('check_key');
            $table->text('severity');
            $table->text('message');
            $table->timestampTz('opened_at')->index();
            $table->timestampTz('closed_at')->nullable();
            $table->timestampTz('notified_at')->nullable();
        });
        DB::statement("ALTER TABLE monitor_incidents ADD CONSTRAINT monitor_incidents_severity_known CHECK (severity IN ('warn', 'error'))");
        DB::statement('CREATE UNIQUE INDEX monitor_incidents_one_open_per_check ON monitor_incidents (check_key) WHERE closed_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('monitor_incidents');
        Schema::dropIfExists('app_logs');
    }
};
