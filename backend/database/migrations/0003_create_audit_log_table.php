<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Append-only audit log: who did what, when and from where. A trigger refuses UPDATE and DELETE, and TRUNCATE is
 * refused as well, so a row can never be changed or removed through the application or by accident. Never store
 * passwords, tokens or the content of personal data here; metadata holds ids and reasons only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_log', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->timestampTz('occurred_at')->useCurrent()->index();
            $table->foreignUuid('actor_id')->nullable()->index()->constrained('users')->restrictOnDelete();
            $table->text('action')->index();
            $table->text('subject_type')->nullable();
            $table->uuid('subject_id')->nullable();
            $table->ipAddress('ip')->nullable();
            $table->jsonb('metadata')->default('{}');
            $table->index(['subject_type', 'subject_id']);
        });

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION audit_log_append_only() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'audit_log is append-only (% not allowed)', TG_OP;
            END;
            $$;
            CREATE TRIGGER audit_log_no_update_delete BEFORE UPDATE OR DELETE ON audit_log
                FOR EACH ROW EXECUTE FUNCTION audit_log_append_only();
            CREATE TRIGGER audit_log_no_truncate BEFORE TRUNCATE ON audit_log
                FOR EACH STATEMENT EXECUTE FUNCTION audit_log_append_only();
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TABLE IF EXISTS audit_log; DROP FUNCTION IF EXISTS audit_log_append_only();');
    }
};
