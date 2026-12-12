<?php

use App\Domains\Blog\PostsController;
use Illuminate\Support\Facades\Route;

// Blog posts: right "content". Only uuids after /blog/, so the categories and tags (/blog/categorieen-en-tags) stay free.
Route::middleware(['auth:sanctum', 'can:content', 'throttle:pages'])->prefix('blog')->controller(PostsController::class)->group(function (): void {
    Route::get('/', 'index')->name('posts.index');
    Route::post('/', 'store')->name('posts.store');
    Route::get('/{post}', 'show')->whereUuid('post')->name('posts.show');
    Route::delete('/{post}', 'destroy')->whereUuid('post')->name('posts.destroy');
    Route::put('/{post}/concept', 'saveDraft')->whereUuid('post')->name('posts.draft');
    Route::delete('/{post}/concept', 'discardDraft')->whereUuid('post')->name('posts.draft.discard');
    Route::post('/{post}/publiceren', 'publish')->whereUuid('post')->name('posts.publish');
    Route::post('/{post}/versies/{revision}/terugzetten', 'restore')->whereUuid(['post', 'revision'])->name('posts.restore');
    Route::patch('/{post}/adres', 'changeSlug')->whereUuid('post')->name('posts.move');
    Route::patch('/{post}/kenmerken', 'setDetails')->whereUuid('post')->name('posts.details');
    Route::patch('/{post}/online', 'setOnline')->whereUuid('post')->name('posts.online');
});
