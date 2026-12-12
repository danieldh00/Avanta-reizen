<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One row per clean-up round of the retention rules (Domains/Retention): when, by the schedule or by hand, and how many
 * records each rule removed or anonymised. Counts only: never which records or whose data.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('retention_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->text('trigger');
            $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('started_at')->index();
            $table->timestampTz('finished_at')->nullable();
            $table->jsonb('counts')->default('{}');
            $table->boolean('failed')->default(false);
        });
        DB::statement("ALTER TABLE retention_runs ADD CONSTRAINT retention_runs_trigger_known CHECK (\"trigger\" IN ('schedule', 'manual'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('retention_runs');
    }
};
