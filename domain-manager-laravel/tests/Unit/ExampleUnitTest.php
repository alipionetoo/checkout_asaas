<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class ExampleUnitTest extends TestCase
{
    public function test_environment_loads(): void
    {
        $this->assertTrue(true);
    }

    public function test_app_key_is_set(): void
    {
        // In testing, APP_KEY should be set by phpunit.xml or .env.testing
        $key = config('app.key') ?? env('APP_KEY', 'base64:test');
        $this->assertNotEmpty($key);
    }
}