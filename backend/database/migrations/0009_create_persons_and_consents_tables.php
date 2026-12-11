<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Participants (persons) and their consents (phase 2.B1). One person, many bookings (bookings follow in 2.B3).
 *
 * Name, address and contact are plain text (office searches and calls). Special and identity data are sealed per
 * block with the vault (cast SealedJson, context persons:<column>:<id>, docs/beveiliging/SLEUTELBELEID.md), so
 * rights can differ per block. match_key is an HMAC (derived vault key) over e-mail address and birth date: finding
 * the same person without storing the birth date readable. duplicate_of marks a possible duplicate; office decides.
 *
 * consents.booking_id gets its foreign key with the bookings table (expand first, constrain later).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('persons', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->text('gender')->default('');
            $table->text('first_names');
            $table->text('call_name')->default('');
            $table->text('last_name');
            $table->text('email');
            $table->text('mobile')->default('');
            $table->text('phone')->default('');
            $table->text('street')->default('');
            $table->text('postal_code')->default('');
            $table->text('city')->default('');
            $table->text('occupation')->default('');
            $table->text('match_key');
            $table->text('identity_data')->nullable();
            $table->text('special_data')->nullable();
            $table->text('health_data')->nullable();
            $table->text('emergency_data')->nullable();
            $table->text('guardian_data')->nullable();
            $table->uuid('duplicate_of')->nullable();
            $table->timestampTz('anonymized_at')->nullable();
            $table->timestampTz('last_activity_at')->useCurrent();
            $table->timestampsTz();
            $table->index('match_key');
        });
        // Self reference after the table exists (the primary key must be there first).
        Schema::table('persons', function (Blueprint $table) {
            $table->foreign('duplicate_of')->references('id')->on('persons')->nullOnDelete();
        });
        DB::statement('CREATE INDEX persons_email_index ON persons (lower(email))');
        DB::statement('CREATE INDEX persons_name_index ON persons (lower(last_name), lower(first_names), id)');
        DB::statement('CREATE INDEX persons_duplicate_of_index ON persons (duplicate_of) WHERE duplicate_of IS NOT NULL');
        DB::statement("ALTER TABLE persons ADD CONSTRAINT persons_gender_known CHECK (gender IN ('', 'man', 'vrouw'))");
        DB::statement('ALTER TABLE persons ADD CONSTRAINT persons_not_own_duplicate CHECK (duplicate_of IS NULL OR duplicate_of <> id)');

        Schema::create('consents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('person_id')->constrained('persons')->cascadeOnDelete();
            $table->uuid('booking_id')->nullable();
            $table->text('kind');
            $table->text('given_by')->default('deelnemer');
            $table->text('text_version');
            $table->timestampTz('given_at')->useCurrent();
            $table->timestampTz('withdrawn_at')->nullable();
            $table->index('person_id');
            $table->index('booking_id');
        });
        DB::statement("ALTER TABLE consents ADD CONSTRAINT consents_kind_known CHECK (kind IN ('voorwaarden', 'art9_religie', 'art9_gezondheid', 'ouder_voogd'))");
        DB::statement("ALTER TABLE consents ADD CONSTRAINT consents_given_by_known CHECK (given_by IN ('deelnemer', 'ouder_voogd'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('consents');
        Schema::dropIfExists('persons');
    }
};
