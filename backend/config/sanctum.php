<?php

use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Laravel\Sanctum\Http\Middleware\AuthenticateSession;

/*
 * Sanctum in SPA mode: the SPA and the API share one origin (nginx in front, docs/adr/0003), so authentication is
 * the session cookie. SANCTUM_STATEFUL_DOMAINS lists the hosts of that origin; the default covers local development
 * (Vite dev server and preview) only.
 */
return [
    'stateful' => explode(',', (string) env('SANCTUM_STATEFUL_DOMAINS', 'localhost,localhost:5173,localhost:4173,127.0.0.1,127.0.0.1:5173,127.0.0.1:4173,127.0.0.1:8000')),
    'guard' => ['web'],
    'expiration' => null,
    'token_prefix' => '',
    'middleware' => [
        'authenticate_session' => AuthenticateSession::class,
        'encrypt_cookies' => EncryptCookies::class,
        'validate_csrf_token' => ValidateCsrfToken::class,
    ],
];
