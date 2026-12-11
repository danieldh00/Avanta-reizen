<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The photo library. The files live on disk only (disk "media", in the backup), never in the database (decision
 * 11-12-2026). `variants` maps a width to a WebP file name; an upload keeps no original, so EXIF and GPS data are gone.
 * `legacy_url` is the address on the old WordPress site, for the import (unique, empty for uploads).
 *
 * uploaded_by is deliberately not a foreign key: a user must stay erasable (GDPR art. 17).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->text('source');
            $table->text('status');
            $table->text('legacy_url')->nullable()->unique();
            $table->text('title')->default('');
            $table->text('alt_text')->default('');
            $table->text('caption')->default('');
            $table->text('photographer')->default('');
            $table->integer('width')->nullable();
            $table->integer('height')->nullable();
            $table->bigInteger('bytes')->default(0);
            $table->jsonb('variants')->default('{}');
            $table->uuid('uploaded_by')->nullable();
            $table->timestampsTz();
            $table->index(['created_at', 'id']);
        });

        DB::statement("ALTER TABLE media ADD CONSTRAINT media_source_known CHECK (source IN ('upload', 'import'))");
        DB::statement("ALTER TABLE media ADD CONSTRAINT media_status_known CHECK (status IN ('processing', 'ready', 'failed'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('media');
    }
};
