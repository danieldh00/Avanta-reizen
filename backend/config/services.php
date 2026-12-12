<?php

return [

    // Webhook and heartbeat of the monitoring (App\Support\Net\PublicHttp): only public https addresses; true only
    // for local development.
    'public_http' => [
        'allow_private' => (bool) env('PUBLIC_HTTP_ALLOW_PRIVATE', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    // The server-rendered public site posts its forms to /api/public on behalf of the visitor. With this shared token
    // (header X-Avanta-Site-Token) the API takes the visitor's address from X-Avanta-Visitor-Ip, for the limits per
    // visitor and the captcha check (App\Support\PublicForms\VisitorAddress). Empty: only the connecting address counts.
    'public_site' => [
        'token' => env('AVANTA_SITE_TOKEN'),
        'token_file' => env('AVANTA_SITE_TOKEN_FILE'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
