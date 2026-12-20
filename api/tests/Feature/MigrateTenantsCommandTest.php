<?php

namespace Tests\Feature;

use App\Console\Commands\MigrateTenants;
use App\Models\Tenant;
use App\Services\TenantDatabaseManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Mockery;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;

class MigrateTenantsCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', [
            '--database' => 'tenant_registry',
            '--path' => 'database/migrations/tenant_registry',
        ])->assertExitCode(0);
    }

    public function test_it_migrates_the_requested_active_tenant_only_and_restores_the_connection(): void
    {
        $previousConnection = \Illuminate\Support\Facades\DB::getDefaultConnection();
        $target = $this->tenant('mothership', true);
        $this->tenant('other', true);
        $this->tenant('inactive', false);

        $manager = Mockery::mock(TenantDatabaseManager::class);
        $manager->shouldReceive('connect')->once()->with(Mockery::on(
            fn (Tenant $tenant) => $tenant->is($target),
        ));
        $this->app->instance(TenantDatabaseManager::class, $manager);
        Artisan::shouldReceive('call')->once()->with('migrate', [
            '--database' => 'tenant_runtime', '--force' => true,
        ])->andReturn(0);
        Artisan::shouldReceive('output')->once()->andReturn('Nothing to migrate.');

        $this->assertSame(0, $this->runCommand('mothership'));
        $this->assertSame($previousConnection, \Illuminate\Support\Facades\DB::getDefaultConnection());
    }

    public function test_it_fails_when_the_requested_tenant_is_not_active_or_does_not_exist(): void
    {
        $manager = Mockery::mock(TenantDatabaseManager::class);
        $manager->shouldNotReceive('connect');
        $this->app->instance(TenantDatabaseManager::class, $manager);

        $this->assertSame(1, $this->runCommand('missing'));
    }

    private function tenant(string $slug, bool $active): Tenant
    {
        return Tenant::create([
            'name' => $slug,
            'slug' => $slug,
            'database_name' => 'tenant_'.$slug,
            'database_username' => 'tenant_'.$slug,
            'database_password' => 'test-password',
            'is_active' => $active,
        ]);
    }

    private function runCommand(string $slug): int
    {
        $command = new MigrateTenants;
        $command->setLaravel($this->app);

        return $command->run(
            new ArrayInput(['slug' => $slug], $command->getDefinition()),
            new BufferedOutput,
        );
    }
}
