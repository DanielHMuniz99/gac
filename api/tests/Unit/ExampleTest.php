<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class ExampleTest extends TestCase
{
    /**
     * A basic test example.
     */
    public function test_that_true_is_true(): void
    {
        $this->assertTrue(true);
    }

    public function test_test_runner_forces_isolated_databases(): void
    {
        $this->assertSame('testing', getenv('APP_ENV'));
        $this->assertSame('sqlite', getenv('DB_CONNECTION'));
        $this->assertSame(':memory:', getenv('DB_DATABASE'));
        $this->assertSame('', getenv('DB_URL'));
        $this->assertSame('sqlite', getenv('TENANT_REGISTRY_DB_CONNECTION'));
        $this->assertSame(':memory:', getenv('TENANT_REGISTRY_DB_DATABASE'));
        $this->assertSame('', getenv('TENANT_REGISTRY_DB_URL'));
        $this->assertSame('', getenv('TENANCY_ENABLED'));
    }
}
