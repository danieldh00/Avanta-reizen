<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the WordPress import did with every record of the old site: the row it became here (without a foreign key: a
 * row that is gone was deleted in the CRM and must not come back), a hash per field of what the old site said, and
 * when the content was last written. With that a later run updates what nobody touched and leaves the rest alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_records', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->text('kind');
            $table->text('source_key');
            $table->uuid('record_id');
            $table->jsonb('field_hashes')->default('{}');
            // Null: the content here was never written by the import (only linked), so it belongs to the CRM.
            $table->timestampTz('written_at')->nullable();
            $table->timestampsTz();
            $table->unique(['kind', 'source_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_records');
    }
};
