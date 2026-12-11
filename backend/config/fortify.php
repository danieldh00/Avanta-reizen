<?php

/*
 * Fortify headless (docs/adr/0007): JSON endpoints only, under /api/auth, behind the stateful api middleware of
 * Sanctum (session cookie + XSRF-TOKEN for requests from the SPA's own origin). No registration: users are invited.
 * Password reset and two-factor authentication are switched on in later packages.
 */
$appUrl = env('APP_URL');
$appUrl = is_string($appUrl) ? $appUrl : 'http://localhost';

return [
    'guard' => 'web',
    'passwords' => 'users',
    'username' => 'email',
    'email' => 'email',
    'lowercase_usernames' => true,
    'home' => '/',
    'prefix' => 'api/auth',
    'domain' => null,
    'middleware' => ['api'],
    'limiters' => [
        'login' => 'login',
        'two-factor' => 'two-factor',
        'passkeys' => 'passkeys',
    ],
    'views' => false,
    'passkeys' => [
        'relying_party_id' => parse_url($appUrl, PHP_URL_HOST),
        'allowed_origins' => [$appUrl],
        'timeout' => 60000,
    ],
    'features' => [],
];
