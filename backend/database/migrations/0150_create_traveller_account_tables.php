<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The traveller account, apart from the staff of the CRM (`users`, `sessions`): `customer_accounts` (the confirmed
 * e-mail address and the password hash), `customer_sessions` (the cookie token as a hash and the moment until which a code by e-mail unlocks sensitive actions) and `customer_tokens` (one-time links and codes,
 * only as hashes, with their expiry and the attempts used). An unconfirmed account disappears after seven days
 * (`traveller:purge`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_accounts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->text('email')->unique();
            $table->text('password');
            $table->timestampTz('verified_at')->nullable();
            $table->timestampTz('last_login_at')->nullable();
            $table->timestampTz('password_changed_at')->nullable();
            $table->timestampsTz();
            $table->index(['verified_at', 'created_at']);
        });
        DB::statement('ALTER TABLE customer_accounts ADD CONSTRAINT customer_accounts_email_lower CHECK (email = lower(email))');

        Schema::create('customer_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->text('token_hash')->unique();
            $table->foreignUuid('account_id')->constrained('customer_accounts')->cascadeOnDelete();
            $table->timestampTz('expires_at');
            $table->timestampTz('last_seen_at');
            $table->timestampTz('step_up_until')->nullable();
            $table->timestampsTz();
            $table->index('account_id');
            $table->index('expires_at');
        });

        Schema::create('customer_tokens', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->text('token_hash')->unique();
            $table->foreignUuid('account_id')->constrained('customer_accounts')->cascadeOnDelete();
            $table->text('purpose');
            $table->timestampTz('expires_at');
            $table->timestampTz('used_at')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestampTz('created_at');
            $table->index(['account_id', 'purpose', 'created_at']);
            $table->index('expires_at');
        });
        DB::statement("ALTER TABLE customer_tokens ADD CONSTRAINT customer_tokens_purpose_known CHECK (purpose IN ('bevestigen', 'herstellen', 'melding', 'code'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_tokens');
        Schema::dropIfExists('customer_sessions');
        Schema::dropIfExists('customer_accounts');
    }
};
