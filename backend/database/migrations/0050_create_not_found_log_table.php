<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The 404 log of the public site (2.A9): one row per address that was asked for and not found, with a counter, so the
 * office sees which old addresses still get visitors and can turn them into a redirect. Only the path (never the
 * query string) and the host of the referring site are kept, no visitor data. The table is capped by the application.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('not_found_log', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->text('path')->unique();
            $table->integer('hits')->default(1);
            $table->text('referrer_host')->default('');
            $table->timestampTz('first_seen_at');
            $table->timestampTz('last_seen_at');
            $table->index(['hits', 'last_seen_at']);
        });
        DB::statement("ALTER TABLE not_found_log ADD CONSTRAINT not_found_log_path_shape CHECK (left(path, 1) = '/' AND length(path) <= 500)");
    }

    public function down(): void
    {
        Schema::dropIfExists('not_found_log');
    }
};
