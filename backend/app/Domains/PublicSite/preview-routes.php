<?php

use App\Domains\PublicSite\PreviewController;
use App\Domains\PublicSite\PreviewLinks;
use Illuminate\Support\Facades\Route;

// Preview of a concept: asking for the address needs the right "content", reading it needs the token in the address.
Route::middleware(['auth:sanctum', 'can:content', 'throttle:pages'])->controller(PreviewController::class)->group(function (): void {
    Route::post('/paginas/{page}/voorbeeld', 'page')->whereUuid('page')->name('pages.preview');
    Route::post('/blog/{post}/voorbeeld', 'post')->whereUuid('post')->name('posts.preview');
});
Route::middleware(['throttle:public'])->get('/public/voorbeeld/{token}', [PreviewController::class, 'show'])
    ->where('token', '[A-Za-z0-9]{'.PreviewLinks::TOKEN_LENGTH.'}')->name('public.preview');
