<?php

use App\Domains\Identity\ProtectTwoFactorSetup;
use Laravel\Fortify\Features;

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
    // Every Fortify route also has the general identity limit (per IP); login and the 2FA challenge have their own on top.
    'middleware' => ['api', 'throttle:identity', ProtectTwoFactorSetup::class],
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
    // Two-factor authentication (TOTP and recovery codes, phase 3.6): set up only after confirming the password, and
    // only active once confirmed with a first code. Fortify encrypts the secret and the codes with APP_KEY.
    'features' => [
        Features::twoFactorAuthentication(['confirm' => true, 'confirmPassword' => true]),
    ],
];
