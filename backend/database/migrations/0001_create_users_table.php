<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Users of the CRM, Beheer and the traveller account. E-mail addresses are stored in lower case (Fortify
 * lowercase_usernames) and are unique. Two-factor columns follow in their own migration (docs/adr/0007).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->text('name');
            $table->text('email')->unique();
            $table->timestampTz('email_verified_at')->nullable();
            $table->text('password');
            $table->rememberToken();
            $table->timestampsTz();
        });

        DB::statement('ALTER TABLE users ADD CONSTRAINT users_email_lower CHECK (email = lower(email))');
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
