<?php

namespace Tests\Feature\Identity;

use Tests\TestCase;

/**
 * The host of APP_URL must be a stateful Sanctum domain: otherwise the API does not start the session for the SPA and
 * /api/me answers 401 right after a successful login (seen on the test environment).
 */
class SanctumStatefulTest extends TestCase
{
    public function test_app_url_host_is_stateful_next_to_the_configured_domains(): void
    {
        $previous = getenv('APP_URL');
        putenv('APP_URL=https://avanta.example.test');

        try {
            $config = require config_path('sanctum.php');
        } finally {
            $previous === false ? putenv('APP_URL') : putenv('APP_URL='.$previous);
        }

        $this->assertContains('avanta.example.test', $config['stateful']);
        $this->assertContains('localhost', $config['stateful']);
    }
}
