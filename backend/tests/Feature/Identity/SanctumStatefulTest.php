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
        $stateful = $this->statefulFor('https://avanta.example.test');

        $this->assertContains('avanta.example.test', $stateful);
        $this->assertContains('localhost', $stateful);
    }

    public function test_a_port_in_app_url_is_kept(): void
    {
        $stateful = $this->statefulFor('https://avanta.example.test:8443');

        $this->assertContains('avanta.example.test:8443', $stateful);
        $this->assertContains('avanta.example.test', $stateful);
    }

    public function test_an_explicit_default_port_still_lists_the_bare_host(): void
    {
        // The browser sends no ":443" in Origin or Referer, so the bare host must be there.
        $this->assertContains('avanta.example.test', $this->statefulFor('https://avanta.example.test:443'));
    }

    public function test_an_empty_or_invalid_app_url_adds_nothing(): void
    {
        $default = $this->statefulFor('');

        $this->assertSame($default, $this->statefulFor('not a url'));
        $this->assertNotContains('', $default);
    }

    public function test_a_host_that_is_already_listed_appears_once(): void
    {
        $stateful = $this->statefulFor('http://localhost');

        $this->assertSame(1, count(array_keys($stateful, 'localhost', true)));
    }

    /**
     * Loads config/sanctum.php with the given APP_URL. env() reads $_ENV and $_SERVER before putenv, so all three are
     * set (and restored), whatever phpunit.xml or .env.testing say.
     *
     * @return list<string>
     */
    private function statefulFor(string $appUrl): array
    {
        $previousEnv = $_ENV['APP_URL'] ?? null;
        $previousServer = $_SERVER['APP_URL'] ?? null;
        $previousPutenv = getenv('APP_URL');
        $_ENV['APP_URL'] = $_SERVER['APP_URL'] = $appUrl;
        putenv('APP_URL='.$appUrl);

        try {
            /** @var array{stateful: list<string>} $config */
            $config = require config_path('sanctum.php');

            return $config['stateful'];
        } finally {
            if ($previousEnv === null) {
                unset($_ENV['APP_URL']);
            } else {
                $_ENV['APP_URL'] = $previousEnv;
            }
            if ($previousServer === null) {
                unset($_SERVER['APP_URL']);
            } else {
                $_SERVER['APP_URL'] = $previousServer;
            }
            putenv($previousPutenv === false ? 'APP_URL' : 'APP_URL='.$previousPutenv);
        }
    }
}
