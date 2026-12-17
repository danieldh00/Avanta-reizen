<?php

use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Laravel\Sanctum\Http\Middleware\AuthenticateSession;

/*
 * Sanctum in SPA mode: the SPA and the API share one origin (nginx in front, docs/adr/0003), so authentication is
 * the session cookie. SANCTUM_STATEFUL_DOMAINS lists the hosts of that origin; the default covers local development
 * (Vite dev server and preview) only. The host of APP_URL is always stateful as well (as in Sanctum's own default):
 * without it the API does not start the session for the SPA, so /api/me answers 401 right after a successful login.
 */
$appHost = parse_url((string) env('APP_URL', ''), PHP_URL_HOST);
$appPort = parse_url((string) env('APP_URL', ''), PHP_URL_PORT);

return [
    'stateful' => array_values(array_filter(array_unique([
        ...explode(',', (string) env('SANCTUM_STATEFUL_DOMAINS', 'localhost,localhost:5173,localhost:4173,127.0.0.1,127.0.0.1:5173,127.0.0.1:4173,127.0.0.1:8000')),
        ...(is_string($appHost) && $appHost !== '' ? [$appHost, ...($appPort ? [$appHost.':'.$appPort] : [])] : []),
    ]))),
    'guard' => ['web'],
    'expiration' => null,
    'token_prefix' => '',
    'middleware' => [
        'authenticate_session' => AuthenticateSession::class,
        'encrypt_cookies' => EncryptCookies::class,
        'validate_csrf_token' => ValidateCsrfToken::class,
    ],
];
