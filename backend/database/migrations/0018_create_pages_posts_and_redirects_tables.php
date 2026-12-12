<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pages and blog of the public site, built from blocks (2.A7), and the redirects of the site.
 *
 * pages: one row per page on its full path (`/` is the homepage). The published state is in the columns (title,
 * pretitle, intro, header photo, SEO texts, `blocks` as a JSON list); `draft` holds the concept being edited (the same
 * fields as JSON, NULL when nothing is open) and `draft_version` counts every change, so two tabs never overwrite each
 * other. `body_html` is the text from the WordPress import, shown as one text block until the page is published in the
 * CRM (`managed_in_crm`, after which the import leaves it alone). A new page starts offline.
 * page_revisions: every publication as a version, to restore as a concept.
 *
 * posts / post_revisions: blog posts on /<slug>/, the same model plus `excerpt`, the post date `published_at` (in the
 * future = scheduled), `featured` (at most one) and the categories and tags in post_term_links (post_terms from 0015).
 *
 * redirects: old address → new address (301 or 302), filled automatically when the address of a page, post, trip,
 * guide or category changes, and by hand in Beheer. Photos in blocks are library ids inside the JSON (no foreign key):
 * a deleted photo is skipped when the page is shown.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->createPages();
        $this->createPosts();
        $this->createRedirects();
    }

    private function createPages(): void
    {
        Schema::create('pages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->integer('legacy_page')->nullable()->unique();
            $table->text('path')->unique();
            $table->text('title');
            $table->text('pretitle')->default('');
            $table->text('intro')->default('');
            $table->foreignUuid('image_media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->jsonb('blocks')->default(DB::raw("'[]'::jsonb"));
            $table->text('seo_title')->default('');
            $table->text('seo_description')->default('');
            $table->text('body_html')->default('');
            $table->boolean('published')->default(false);
            $table->boolean('managed_in_crm')->default(false);
            $table->jsonb('draft')->nullable();
            $table->integer('draft_version')->default(0);
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->index('image_media_id');
        });
        DB::statement("ALTER TABLE pages ADD CONSTRAINT pages_path_shape CHECK (path = '/' OR path ~ '^(/[a-z0-9]+(-[a-z0-9]+)*)+/$')");
        DB::statement("ALTER TABLE pages ADD CONSTRAINT pages_blocks_list CHECK (jsonb_typeof(blocks) = 'array')");

        Schema::create('page_revisions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('page_id')->constrained('pages')->cascadeOnDelete();
            $table->integer('version');
            $table->text('title');
            $table->text('pretitle')->default('');
            $table->text('intro')->default('');
            $table->foreignUuid('image_media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->jsonb('blocks')->default(DB::raw("'[]'::jsonb"));
            $table->text('seo_title')->default('');
            $table->text('seo_description')->default('');
            $table->text('note')->default('');
            $table->foreignUuid('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('published_at');
            $table->unique(['page_id', 'version']);
        });
    }

    private function createPosts(): void
    {
        Schema::create('posts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->integer('legacy_post')->nullable()->unique();
            $table->text('slug')->unique();
            $table->text('title');
            $table->text('intro')->default('');
            $table->text('excerpt')->default('');
            $table->foreignUuid('image_media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->jsonb('blocks')->default(DB::raw("'[]'::jsonb"));
            $table->text('seo_title')->default('');
            $table->text('seo_description')->default('');
            $table->text('body_html')->default('');
            $table->timestampTz('published_at')->nullable();
            $table->boolean('published')->default(false);
            $table->boolean('featured')->default(false);
            $table->boolean('managed_in_crm')->default(false);
            $table->jsonb('draft')->nullable();
            $table->integer('draft_version')->default(0);
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->index(['published', 'published_at']);
            $table->index('image_media_id');
        });
        DB::statement("ALTER TABLE posts ADD CONSTRAINT posts_slug_shape CHECK (slug ~ '^[a-z0-9]+(-[a-z0-9]+)*$')");
        DB::statement("ALTER TABLE posts ADD CONSTRAINT posts_blocks_list CHECK (jsonb_typeof(blocks) = 'array')");
        DB::statement('CREATE UNIQUE INDEX posts_one_featured ON posts (featured) WHERE featured');

        Schema::create('post_revisions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('post_id')->constrained('posts')->cascadeOnDelete();
            $table->integer('version');
            $table->text('title');
            $table->text('intro')->default('');
            $table->text('excerpt')->default('');
            $table->foreignUuid('image_media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->jsonb('blocks')->default(DB::raw("'[]'::jsonb"));
            $table->text('seo_title')->default('');
            $table->text('seo_description')->default('');
            $table->timestampTz('post_date')->nullable();
            $table->text('note')->default('');
            $table->foreignUuid('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('published_at');
            $table->unique(['post_id', 'version']);
        });

        Schema::create('post_term_links', function (Blueprint $table) {
            $table->foreignUuid('post_id')->constrained('posts')->cascadeOnDelete();
            $table->foreignUuid('post_term_id')->constrained('post_terms')->cascadeOnDelete();
            $table->primary(['post_id', 'post_term_id']);
            $table->index('post_term_id');
        });
    }

    private function createRedirects(): void
    {
        Schema::create('redirects', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->text('from_path')->unique();
            $table->text('to_url');
            $table->smallInteger('status')->default(301);
            $table->text('note')->default('');
            $table->integer('hits')->default(0);
            $table->timestampTz('last_hit_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->index('to_url');
        });
        DB::statement('ALTER TABLE redirects ADD CONSTRAINT redirects_status_known CHECK (status IN (301, 302))');
        DB::statement("ALTER TABLE redirects ADD CONSTRAINT redirects_from_path_shape CHECK (left(from_path, 1) = '/' AND from_path <> to_url)");
    }

    public function down(): void
    {
        Schema::dropIfExists('redirects');
        Schema::dropIfExists('post_term_links');
        Schema::dropIfExists('post_revisions');
        Schema::dropIfExists('posts');
        Schema::dropIfExists('page_revisions');
        Schema::dropIfExists('pages');
    }
};
