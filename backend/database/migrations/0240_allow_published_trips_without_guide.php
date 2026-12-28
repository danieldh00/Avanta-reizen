<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A trip may be online while its guide is not known yet (the site then shows "reisleider volgt"): the domain rule is
 * at most one guide per trip, filled in later. The column itself already allows that.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE trips DROP CONSTRAINT IF EXISTS trips_published_has_guide');
    }

    public function down(): void
    {
        // NOT VALID: trips that are online without a guide by then stay as they are.
        DB::statement('ALTER TABLE trips ADD CONSTRAINT trips_published_has_guide CHECK (NOT published OR guide_id IS NOT NULL) NOT VALID');
    }
};
