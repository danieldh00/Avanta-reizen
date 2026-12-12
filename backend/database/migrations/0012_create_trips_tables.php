<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Trips (reizen): one row is one departure, shown on /reis/<slug>/ of the public site. Money is in cents (integer,
 * never negative); dates are plain dates (no time). A trip has at most one guide (domain rule: exactly one before it
 * goes online); a guide with trips cannot be deleted (RESTRICT). The hero and card photo come from the library (null
 * when that photo is deleted). `legacy_post` is the WordPress post id, for the import. `capacity` empty = unknown.
 * `body_html` is added now and becomes editable once the HTML sanitiser of the CMS exists. A new trip starts offline.
 *
 * trip_category_links: the travel types, destinations and other categories of a trip; a category in use cannot be
 * deleted (RESTRICT), merging moves the links. trip_gallery: the gallery photos in a fixed order.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trips', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->integer('legacy_post')->nullable()->unique();
            $table->text('slug')->unique();
            $table->text('title');
            $table->text('trip_code')->nullable();
            $table->text('tagline')->default('');
            $table->text('summary')->default('');
            $table->text('body_html')->default('');
            $table->date('departure_date');
            $table->text('duration_label')->default('');
            $table->integer('duration_days')->nullable();
            $table->integer('price_cents')->nullable();
            $table->integer('old_price_cents')->nullable();
            $table->date('offer_until')->nullable();
            $table->integer('extra_costs_cents')->nullable();
            $table->integer('deposit_cents')->nullable();
            $table->text('price_note')->default('');
            $table->text('status_label')->default('');
            $table->integer('capacity')->nullable();
            $table->boolean('guaranteed')->default(false);
            $table->boolean('fully_booked')->default(false);
            $table->boolean('is_new')->default(false);
            $table->foreignUuid('guide_id')->nullable()->constrained('guides')->restrictOnDelete();
            $table->foreignUuid('hero_media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->foreignUuid('card_media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->text('gallery_title')->default('');
            $table->text('gallery_subtitle')->default('');
            $table->boolean('published')->default(false);
            $table->timestampsTz();
            $table->index(['published', 'departure_date']);
            $table->index('departure_date');
            $table->index('guide_id');
            $table->index('hero_media_id');
            $table->index('card_media_id');
        });
        DB::statement("ALTER TABLE trips ADD CONSTRAINT trips_slug_shape CHECK (slug ~ '^[a-z0-9]+(-[a-z0-9]+)*$')");
        DB::statement('ALTER TABLE trips ADD CONSTRAINT trips_money_not_negative CHECK ((price_cents IS NULL OR price_cents >= 0)
            AND (old_price_cents IS NULL OR old_price_cents >= 0) AND (extra_costs_cents IS NULL OR extra_costs_cents >= 0)
            AND (deposit_cents IS NULL OR deposit_cents >= 0))');
        // Domain rule: a trip on the site has exactly one guide.
        DB::statement('ALTER TABLE trips ADD CONSTRAINT trips_published_has_guide CHECK (NOT published OR guide_id IS NOT NULL)');
        DB::statement('ALTER TABLE trips ADD CONSTRAINT trips_capacity_range CHECK (capacity IS NULL OR capacity BETWEEN 0 AND 10000)');
        DB::statement('ALTER TABLE trips ADD CONSTRAINT trips_duration_range CHECK (duration_days IS NULL OR duration_days BETWEEN 1 AND 366)');
        DB::statement('CREATE INDEX trips_trip_code_lower ON trips (lower(trip_code))');

        Schema::create('trip_category_links', function (Blueprint $table) {
            $table->foreignUuid('trip_id')->constrained('trips')->cascadeOnDelete();
            $table->foreignUuid('category_id')->constrained('trip_categories')->restrictOnDelete();
            $table->primary(['trip_id', 'category_id']);
            $table->index('category_id');
        });

        Schema::create('trip_gallery', function (Blueprint $table) {
            $table->foreignUuid('trip_id')->constrained('trips')->cascadeOnDelete();
            $table->foreignUuid('media_id')->constrained('media')->cascadeOnDelete();
            $table->integer('position');
            $table->primary(['trip_id', 'media_id']);
            $table->index('media_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trip_gallery');
        Schema::dropIfExists('trip_category_links');
        Schema::dropIfExists('trips');
    }
};
