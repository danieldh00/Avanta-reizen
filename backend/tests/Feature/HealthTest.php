<?php

namespace Tests\Feature;

use Tests\Support\ApiContract;
use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_health_check_answers(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_status_returns_only_name_and_version(): void
    {
        $response = $this->getJson('/api/status')
            ->assertOk()
            ->assertExactJson(['name' => config('app.name'), 'version' => config('app.version')]);
        ApiContract::assertMatches($response, 'system.status');
    }

    public function test_status_is_throttled(): void
    {
        for ($attempt = 0; $attempt < 60; $attempt++) {
            $this->getJson('/api/status')->assertOk();
        }

        $this->getJson('/api/status')->assertStatus(429);
    }

    public function test_there_are_no_web_routes(): void
    {
        $this->get('/')->assertNotFound();
        $this->getJson('/')->assertNotFound()->assertHeader('Content-Type', 'application/json');
    }
}
