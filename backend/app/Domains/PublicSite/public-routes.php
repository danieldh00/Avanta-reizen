<?php

use App\Domains\PublicSite\PublicContentController;
use App\Domains\PublicSite\PublicTripsController;
use App\Support\Http\RejectBrokenText;
use Illuminate\Support\Facades\Route;

// Public read API for the public site: open (no session), limit "public" per address, only published content.
Route::middleware(['throttle:public'])->prefix('public')->controller(PublicTripsController::class)->group(function (): void {
    $slug = '[a-z0-9]+(-[a-z0-9]+)*';
    Route::get('/reizen', 'index')->name('public.trips');
    Route::get('/reizen/kenmerken', 'facets')->name('public.trips.facets');
    Route::get('/reizen/oud/{legacyId}', 'legacy')->where('legacyId', '[0-9]{1,9}')->name('public.trips.legacy');
    Route::get('/reizen/{slug}', 'show')->where('slug', $slug)->name('public.trips.show');
    Route::get('/reistypes', 'categories')->name('public.categories');
    Route::get('/reistypes/{slug}', 'category')->where('slug', $slug)->name('public.categories.show');
    Route::get('/reisleiders', 'guides')->name('public.guides');
    Route::get('/reisleiders/{reference}', 'guide')->where('reference', $slug)->name('public.guides.show');
});

// Pages, blog, FAQ, menus, list headers, settings, sitemap, search and redirects (same limit, same rules).
Route::middleware(['throttle:public'])->prefix('public')->controller(PublicContentController::class)->group(function (): void {
    $slug = '[a-z0-9]+(-[a-z0-9]+)*';
    Route::get('/paginas', 'page')->name('public.pages.show')
        ->withoutMiddleware(RejectBrokenText::class); // answers 404 itself: the site then looks for a redirect
    Route::get('/blog', 'posts')->name('public.blog');
    Route::get('/blog/kenmerken', 'highlights')->name('public.blog.highlights');
    Route::get('/blog/selectie', 'selection')->name('public.blog.selection');
    Route::get('/blog/bericht/{slug}', 'post')->where('slug', $slug)->name('public.blog.show');
    Route::get('/blog/term/{kind}/{slug}', 'term')->where(['kind' => 'categorie|tag', 'slug' => $slug])->name('public.blog.term');
    Route::get('/faq', 'faq')->name('public.faq');
    Route::get('/menus', 'menus')->name('public.menus');
    Route::get('/lijstkoppen', 'headers')->name('public.headers');
    Route::get('/site', 'site')->name('public.site');
    Route::get('/sitemap', 'sitemap')->name('public.sitemap');
    Route::get('/zoeken', 'search')->name('public.search');
    Route::get('/doorverwijzing', 'redirect')->name('public.redirect');
    Route::post('/doorverwijzing/treffer', 'redirectHit')->name('public.redirect.hit');
    Route::post('/niet-gevonden', 'notFoundHit')->name('public.not-found.hit');
});
