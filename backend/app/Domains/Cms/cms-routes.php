<?php

use App\Domains\Cms\FaqCategoryController;
use App\Domains\Cms\FaqController;
use App\Domains\Cms\ListHeaderController;
use App\Domains\Cms\ListPage;
use App\Domains\Cms\MenuController;
use App\Domains\Cms\PostTermController;
use Illuminate\Support\Facades\Route;

$listPages = array_column(ListPage::cases(), 'value');

// Small CMS parts: only for the right "content" (roles Beheerder, Kantoor and Redacteur).
Route::middleware(['auth:sanctum', 'can:content', 'throttle:content'])->group(function () use ($listPages): void {
    Route::get('/faq', [FaqController::class, 'index'])->name('faq.index');
    Route::post('/faq/vragen', [FaqController::class, 'store'])->name('faq.store');
    Route::get('/faq/vragen/{faq}', [FaqController::class, 'show'])->whereUuid('faq')->name('faq.show');
    Route::patch('/faq/vragen/{faq}', [FaqController::class, 'update'])->whereUuid('faq')->name('faq.update');
    Route::delete('/faq/vragen/{faq}', [FaqController::class, 'destroy'])->whereUuid('faq')->name('faq.destroy');
    Route::post('/faq/categorieen', [FaqCategoryController::class, 'store'])->name('faq-categories.store');
    Route::patch('/faq/categorieen/{category}', [FaqCategoryController::class, 'update'])->whereUuid('category')->name('faq-categories.update');
    Route::delete('/faq/categorieen/{category}', [FaqCategoryController::class, 'destroy'])->whereUuid('category')->name('faq-categories.destroy');

    Route::get('/menus', [MenuController::class, 'index'])->name('menus.index');
    Route::post('/menus', [MenuController::class, 'store'])->name('menus.store');
    Route::patch('/menus/{item}', [MenuController::class, 'update'])->whereUuid('item')->name('menus.update');
    Route::delete('/menus/{item}', [MenuController::class, 'destroy'])->whereUuid('item')->name('menus.destroy');

    Route::get('/lijstpaginas', [ListHeaderController::class, 'index'])->name('list-headers.index');
    Route::get('/lijstpaginas/{header}', [ListHeaderController::class, 'show'])->whereIn('header', $listPages)->name('list-headers.show');
    Route::patch('/lijstpaginas/{header}', [ListHeaderController::class, 'update'])->whereIn('header', $listPages)->name('list-headers.update');
    Route::put('/lijstpaginas/{header}/foto', [ListHeaderController::class, 'image'])->whereIn('header', $listPages)->name('list-headers.image');

    Route::get('/blog/categorieen-en-tags', [PostTermController::class, 'index'])->name('post-terms.index');
    Route::post('/blog/categorieen-en-tags', [PostTermController::class, 'store'])->name('post-terms.store');
    Route::get('/blog/categorieen-en-tags/{term}', [PostTermController::class, 'show'])->whereUuid('term')->name('post-terms.show');
    Route::patch('/blog/categorieen-en-tags/{term}', [PostTermController::class, 'update'])->whereUuid('term')->name('post-terms.update');
    Route::delete('/blog/categorieen-en-tags/{term}', [PostTermController::class, 'destroy'])->whereUuid('term')->name('post-terms.destroy');
    Route::put('/blog/categorieen-en-tags/{term}/foto', [PostTermController::class, 'image'])->whereUuid('term')->name('post-terms.image');
});
