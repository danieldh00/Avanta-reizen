<?php

/*
 * CORS is switched off: the SPA and the API share one origin behind nginx (docs/adr), so no other site may read API
 * answers. Without paths the HandleCors middleware adds no Access-Control-* headers at all.
 */
return [
    'paths' => [],
    'allowed_methods' => [],
    'allowed_origins' => [],
    'allowed_origins_patterns' => [],
    'allowed_headers' => [],
    'exposed_headers' => [],
    'max_age' => 0,
    'supports_credentials' => false,
];
