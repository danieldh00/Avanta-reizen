<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Reistypes en landen: one table for travel types ("type"), destinations ("bestemming", every country with its ISO
 * 3166-1 code, plus places that are no country such as Schotland) and "overig". The photo comes from the library
 * (image_media_id; null when that photo is deleted). `legacy_term` is the WordPress term id, for the import.
 *
 * media_countries: a library photo belongs to zero or more countries (only categories of kind "bestemming"; the
 * domain code guards the kind).
 *
 * All countries of the world are added here from database/reference/countries-0008.php, as destinations not shown on the
 * home page. `body_html` is added now and becomes editable once the HTML sanitiser of the CMS exists.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trip_categories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->integer('legacy_term')->nullable()->unique();
            $table->text('slug')->unique();
            $table->text('name');
            $table->text('kind');
            $table->text('iso_code')->nullable();
            $table->text('icon')->default('');
            $table->text('intro')->default('');
            $table->text('body_html')->default('');
            $table->foreignUuid('image_media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->integer('sort_order')->default(0);
            $table->boolean('show_on_home')->default(false);
            $table->timestampsTz();
            $table->index(['kind', 'sort_order', 'name']);
        });
        DB::statement("ALTER TABLE trip_categories ADD CONSTRAINT trip_categories_kind_known CHECK (kind IN ('type', 'bestemming', 'overig'))");
        DB::statement("ALTER TABLE trip_categories ADD CONSTRAINT trip_categories_iso_code_shape CHECK (iso_code IS NULL OR iso_code ~ '^[A-Z]{2}$')");
        DB::statement('CREATE UNIQUE INDEX trip_categories_iso_code_unique ON trip_categories (iso_code) WHERE iso_code IS NOT NULL');
        DB::statement("ALTER TABLE trip_categories ADD CONSTRAINT trip_categories_slug_shape CHECK (slug ~ '^[a-z0-9]+(-[a-z0-9]+)*$')");

        Schema::create('media_countries', function (Blueprint $table) {
            $table->foreignUuid('media_id')->constrained('media')->cascadeOnDelete();
            $table->foreignUuid('category_id')->constrained('trip_categories')->cascadeOnDelete();
            $table->primary(['media_id', 'category_id']);
            $table->index('category_id');
        });

        /** @var array<string, array{0: string, 1: string, 2: list<string>}> $countries */
        $countries = require database_path('reference/countries-0008.php');
        $now = now();
        $rows = [];
        foreach ($countries as $code => [$name, $slug]) {
            $rows[] = [
                'id' => (string) Str::uuid7(),
                'slug' => $slug,
                'name' => $name,
                'kind' => 'bestemming',
                'iso_code' => $code,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('trip_categories')->insert($rows);
    }

    public function down(): void
    {
        Schema::dropIfExists('media_countries');
        Schema::dropIfExists('trip_categories');
    }
};
