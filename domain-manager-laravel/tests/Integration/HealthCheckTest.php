<?php

namespace Tests\Integration;

use Illuminate\Foundation\Testing\TestCase;

class HealthCheckTest extends TestCase
{
    public function test_health_endpoint_returns_ok(): void
    {
        $response = $this->getJson('/api/health');
        $response->assertStatus(200)
                 ->assertJson(['ok' => true, 'service' => 'domain-manager-laravel']);
    }
}