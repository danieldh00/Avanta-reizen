<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Columns for the retention rules and for a consent that office records later (additive).
 *
 * persons.blocks_purged_at: when the retention round wiped the sealed blocks. Of the identity block the birth date
 * stays, so a filled block alone does not say whether the wipe was done. Null again as soon as a block changes.
 * consents.given_via: how a consent reached office (by phone, e-mail, on paper or in person); empty for a consent
 * from the booking form.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('persons', function (Blueprint $table) {
            $table->timestampTz('blocks_purged_at')->nullable();
        });
        Schema::table('consents', function (Blueprint $table) {
            $table->text('given_via')->default('');
        });
        DB::statement("ALTER TABLE consents ADD CONSTRAINT consents_given_via_known CHECK (given_via IN ('', 'telefoon', 'e-mail', 'schriftelijk', 'gesprek'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE consents DROP CONSTRAINT consents_given_via_known');
        Schema::table('consents', function (Blueprint $table) {
            $table->dropColumn('given_via');
        });
        Schema::table('persons', function (Blueprint $table) {
            $table->dropColumn('blocks_purged_at');
        });
    }
};
