<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Small CMS parts (package 2.A6): FAQ categories and questions, the two site menus, the headers of the list pages and
 * the categories and tags of the blog.
 *
 * - faq_categories / faqs: every question belongs to exactly one category (restrict: a category with questions stays).
 *   `answer_html` is always cleaned by App\Support\Html\HtmlSanitizer. `managed_in_crm`: the WordPress import (2.A10)
 *   leaves the question alone once it was edited here. `legacy_post` is the WordPress post id, for the import.
 * - menu_items: main menu (one level of submenu) and footer menu, starting with the fixed menus of the current site.
 * - list_headers: pretitle, title, introduction and photo above Reizen, Reisleiders, Blog, FAQ and the booking form;
 *   the five keys are fixed and created here.
 * - post_terms: blog categories (/category/<slug>/) and tags (/tag/<slug>/); the link to posts comes with 2.A7.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->createFaq();
        $this->createMenus();
        $this->createListHeaders();
        $this->createPostTerms();
    }

    private function createFaq(): void
    {
        Schema::create('faq_categories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->text('name');
            $table->integer('sort_order')->default(0);
            $table->timestampsTz();
            $table->index(['sort_order', 'name']);
        });
        DB::statement('CREATE UNIQUE INDEX faq_categories_name_unique ON faq_categories ((lower(name)))');

        Schema::create('faqs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->integer('legacy_post')->nullable()->unique();
            $table->text('slug')->unique();
            $table->text('question');
            $table->text('answer_html')->default('');
            $table->foreignUuid('category_id')->constrained('faq_categories')->restrictOnDelete();
            $table->integer('sort_order')->default(0);
            $table->boolean('managed_in_crm')->default(false);
            $table->timestampsTz();
            $table->index(['category_id', 'sort_order']);
        });
        DB::statement("ALTER TABLE faqs ADD CONSTRAINT faqs_slug_shape CHECK (slug ~ '^[a-z0-9]+(-[a-z0-9]+)*$')");
    }

    private function createMenus(): void
    {
        Schema::create('menu_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->text('menu');
            $table->foreignUuid('parent_id')->nullable();
            $table->text('label');
            $table->text('href');
            $table->integer('sort_order')->default(0);
            $table->timestampsTz();
            $table->index(['menu', 'parent_id', 'sort_order']);
        });
        Schema::table('menu_items', function (Blueprint $table) {
            $table->foreign('parent_id')->references('id')->on('menu_items')->cascadeOnDelete();
        });
        DB::statement("ALTER TABLE menu_items ADD CONSTRAINT menu_items_menu_known CHECK (menu IN ('hoofd', 'voet'))");
        DB::statement("ALTER TABLE menu_items ADD CONSTRAINT menu_items_submenu_in_main CHECK (parent_id IS NULL OR menu = 'hoofd')");

        $now = now();
        $item = fn (string $menu, string $label, string $href, int $order, ?string $parent = null): array => [
            'id' => (string) Str::uuid7(), 'menu' => $menu, 'parent_id' => $parent, 'label' => $label, 'href' => $href,
            'sort_order' => $order, 'created_at' => $now, 'updated_at' => $now,
        ];
        $about = $item('hoofd', 'Over Avanta', '/avanta-reizen/', 20);
        DB::table('menu_items')->insert([
            $item('hoofd', 'Reizen', '/reis/', 10), $about, $item('hoofd', 'Reisleiders', '/reisleider/', 30),
            $item('hoofd', 'Weblog', '/blog/', 40), $item('hoofd', 'Contact', '/contact/', 50),
            $item('voet', 'Het Avantateam', '/avanta-reizen/', 10), $item('voet', 'Weblog', '/blog/', 20),
            $item('voet', 'Contact', '/contact/', 30),
        ]);
        DB::table('menu_items')->insert([
            $item('hoofd', 'Onze manier van reizen', '/avanta-reizen/onzemaniervanreizen/', 10, $about['id']),
            $item('hoofd', 'Het Avantateam', '/avanta-reizen/', 20, $about['id']),
            $item('hoofd', 'Voorpret', '/avanta-reizen/voorpret/', 30, $about['id']),
            $item('hoofd', 'Veelgestelde vragen', '/faq/', 40, $about['id']),
            $item('hoofd', 'Algemene voorwaarden', '/algemene-voorwaarden/', 50, $about['id']),
        ]);
    }

    private function createListHeaders(): void
    {
        Schema::create('list_headers', function (Blueprint $table) {
            $table->text('key')->primary();
            $table->text('pretitle')->default('');
            $table->text('title');
            $table->text('introduction')->default('');
            $table->foreignUuid('image_media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE list_headers ADD CONSTRAINT list_headers_key_known CHECK (key IN ('reis', 'reisleider', 'blog', 'faq', 'aanmelden'))");

        $now = now();
        $header = fn (string $key, string $pretitle, string $title, string $introduction): array => [
            'key' => $key, 'pretitle' => $pretitle, 'title' => $title, 'introduction' => $introduction,
            'created_at' => $now, 'updated_at' => $now,
        ];
        DB::table('list_headers')->insert([
            $header('reis', '40 jaar wereldwijde ervaring', 'Ons reisaanbod', ''),
            $header('reisleider', 'Ervaren avanturiers', 'Reisleiders', 'Ontmoet alvast onze reisleiders!'),
            $header('blog', 'campfire stories', 'Weblog', 'Lees ervaringen van onze reisleiders en deelnemers!'),
            $header('faq', 'Handig om te weten!', 'Veelgestelde vragen', ''),
            $header('aanmelden', 'Ja! Ik ga graag mee op reis', 'Aanmelden', 'Doorloop onderstaande stappen om je aan te melden voor de reis.'),
        ]);
    }

    private function createPostTerms(): void
    {
        Schema::create('post_terms', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->integer('legacy_term')->nullable()->unique();
            $table->text('kind');
            $table->text('slug');
            $table->text('name');
            $table->text('intro')->default('');
            $table->foreignUuid('image_media_id')->nullable()->constrained('media')->nullOnDelete();
            $table->integer('sort_order')->default(0);
            $table->timestampsTz();
            $table->unique(['kind', 'slug']);
            $table->index(['kind', 'sort_order', 'name']);
        });
        DB::statement("ALTER TABLE post_terms ADD CONSTRAINT post_terms_kind_known CHECK (kind IN ('categorie', 'tag'))");
        DB::statement("ALTER TABLE post_terms ADD CONSTRAINT post_terms_slug_shape CHECK (slug ~ '^[a-z0-9]+(-[a-z0-9]+)*$')");
    }

    public function down(): void
    {
        Schema::dropIfExists('post_terms');
        Schema::dropIfExists('list_headers');
        Schema::dropIfExists('menu_items');
        Schema::dropIfExists('faqs');
        Schema::dropIfExists('faq_categories');
    }
};
