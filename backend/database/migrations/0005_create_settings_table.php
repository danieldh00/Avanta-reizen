<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Settings changed in Beheer > Instellingen. Only changed settings have a row; everything else falls back to the
 * default in the field definition (app/Domains/Settings). `value` holds the JSON value; for a secret it holds the
 * Laravel-encrypted string, so the plain secret never reaches the database or a backup.
 *
 * updated_by is deliberately not a foreign key: a user must stay erasable (GDPR art. 17); the audit log keeps who
 * changed what.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->text('key')->unique();
            $table->jsonb('value');
            $table->uuid('updated_by')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
