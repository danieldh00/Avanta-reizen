<?php

namespace Tests\Feature\Identity;

use Tests\TestCase;

/**
 * Same origin only: no Access-Control-* headers, also not for a request from another site; and the CSRF cookie
 * endpoint has its own limit.
 */
class CsrfCookieTest extends TestCase
{
    public function test_the_csrf_cookie_endpoint_sends_no_cors_headers(): void
    {
        $this->withHeaders(['Origin' => 'https://other.example'])
            ->get('/sanctum/csrf-cookie')
            ->assertNoContent()
            ->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    public function test_the_csrf_cookie_endpoint_is_limited_per_ip(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->get('/sanctum/csrf-cookie')->assertNoContent();
        }

        $this->get('/sanctum/csrf-cookie')->assertTooManyRequests();
    }

    public function test_a_preflight_to_the_api_gets_no_cors_headers(): void
    {
        $this->withHeaders(['Origin' => 'https://other.example', 'Access-Control-Request-Method' => 'POST'])
            ->options('/api/auth/login')
            ->assertHeaderMissing('Access-Control-Allow-Origin');
    }
}
