<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Guides (reisleiders): the profile shown on /reisleider/<slug>/ of the public site. The portrait and the second
 * photo come from the library (null when that photo is deleted). `legacy_post` is the WordPress post id, for the
 * import. `body_html` is added now and becomes editable once the HTML sanitiser of the CMS exists. A new guide starts
 * offline (published false).
 *
 * guide_media: the gallery under the guide's page, photos from the library in a fixed order (`position`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guides', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->integer('legacy_post')->nullable()->unique();
            $table->text('slug')->unique();
            $table->text('name');
            $table->text('surname')->default('');
            $table->text('city')->default('');
            $table->text('since')->default('');
            $table->text('quote')->default('');
            $table->text('intro')->default('');
            $table->text('body_html')->default('');
            $table->foreignUuid('portrait_media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->foreignUuid('header_media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->text('gallery_title')->default('');
            $table->text('gallery_subtitle')->default('');
            $table->boolean('published')->default(false);
            $table->integer('sort_order')->default(0);
            $table->timestampsTz();
            $table->index(['sort_order', 'name']);
            $table->index('portrait_media_id');
            $table->index('header_media_id');
        });
        DB::statement("ALTER TABLE guides ADD CONSTRAINT guides_slug_shape CHECK (slug ~ '^[a-z0-9]+(-[a-z0-9]+)*$')");
        DB::statement("ALTER TABLE guides ADD CONSTRAINT guides_since_shape CHECK (since = '' OR since ~ '^(19|20)[0-9]{2}$')");

        Schema::create('guide_media', function (Blueprint $table) {
            $table->foreignUuid('guide_id')->constrained('guides')->cascadeOnDelete();
            $table->foreignUuid('media_id')->constrained('media')->cascadeOnDelete();
            $table->integer('position');
            $table->primary(['guide_id', 'media_id']);
            $table->index('media_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guide_media');
        Schema::dropIfExists('guides');
    }
};
