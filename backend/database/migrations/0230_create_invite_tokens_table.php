<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * `invite_tokens`: the tokens of invitations (only as a hash, 72 hours valid), apart from the reset links in
 * `password_reset_tokens` (one hour). Open invitations of accounts that are not in use yet move along, so a mail that
 * was already sent keeps working. The old rows stay until the nightly clean-up.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invite_tokens', function (Blueprint $table) {
            $table->text('email')->primary();
            $table->text('token');
            $table->timestampTz('created_at')->nullable();
            $table->index('created_at');
        });
        DB::statement(<<<'SQL'
            INSERT INTO invite_tokens (email, token, created_at)
            SELECT tokens.email, tokens.token, tokens.created_at
            FROM password_reset_tokens AS tokens
            JOIN users ON users.email = tokens.email
            WHERE users.email_verified_at IS NULL AND users.last_login_at IS NULL
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('invite_tokens');
    }
};
