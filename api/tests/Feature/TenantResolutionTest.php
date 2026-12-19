<?php

namespace Tests\Feature;

use App\Http\Middleware\ResolveTenant;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PDO;
use Tests\TestCase;

class TenantResolutionTest extends TestCase
{
    use RefreshDatabase;

    private array $tenantDatabaseFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'tenancy.enabled' => true,
            'tenancy.root_domain' => 'platform.test',
        ]);

        $this->artisan('migrate', [
            '--database' => 'tenant_registry',
            '--path' => 'database/migrations/tenant_registry',
        ])->assertExitCode(0);

        Tenant::query()->delete();
    }

    protected function tearDown(): void
    {
        foreach ($this->tenantDatabaseFiles as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }

        parent::tearDown();
    }

    public function test_subdomain_selects_its_database_before_the_request_and_restores_connection_afterward(): void
    {
        Tenant::create([
            'name' => 'Clínica A',
            'slug' => 'clinica-a',
            'database_name' => 'tenant_clinica_a',
            'database_username' => 'tenant_a',
            'database_password' => 'secret-a',
            'is_active' => true,
        ]);

        $storedPassword = DB::connection('tenant_registry')
            ->table('tenants')
            ->where('slug', 'clinica-a')
            ->value('database_password');
        $tenant = Tenant::query()->where('slug', 'clinica-a')->firstOrFail();
        $this->assertNotSame('secret-a', $storedPassword);
        $this->assertSame('secret-a', $tenant->database_password);
        $this->assertArrayNotHasKey('database_password', $tenant->toArray());

        $request = Request::create('https://clinica-a.platform.test/api/session');
        $previousConnection = DB::getDefaultConnection();
        $previousCookie = config('session.cookie');
        $previousSessionConnection = config('session.connection');
        $previousCacheConnection = config('cache.stores.database.connection');

        $response = app(ResolveTenant::class)->handle($request, function (Request $request) use ($previousCookie) {
            $this->assertSame('tenant_runtime', DB::getDefaultConnection());
            $this->assertSame('tenant_clinica_a', config('database.connections.tenant_runtime.database'));
            $this->assertSame('tenant_a', config('database.connections.tenant_runtime.username'));
            $this->assertSame('secret-a', config('database.connections.tenant_runtime.password'));
            $this->assertSame('clinica-a', $request->attributes->get('tenant')->slug);
            $this->assertSame($previousCookie.'-tenant-clinica-a', config('session.cookie'));
            $this->assertSame('tenant_runtime', config('session.connection'));
            $this->assertSame('tenant_runtime', config('cache.stores.database.connection'));

            return response('ok');
        });

        $this->assertSame('ok', $response->getContent());
        $this->assertSame($previousConnection, DB::getDefaultConnection());
        $this->assertSame($previousCookie, config('session.cookie'));
        $this->assertSame($previousSessionConnection, config('session.connection'));
        $this->assertSame($previousCacheConnection, config('cache.stores.database.connection'));
    }

    public function test_unknown_subdomains_are_rejected_without_selecting_a_tenant_database(): void
    {
        $previousConnection = DB::getDefaultConnection();
        $request = Request::create('https://unknown.platform.test/api/session');

        $response = app(ResolveTenant::class)->handle($request, function () {
            $this->fail('A request for an unknown tenant must not be handled.');
        });

        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame($previousConnection, DB::getDefaultConnection());
    }

    public function test_admin_subdomain_uses_a_separate_registry_session_and_cache_context(): void
    {
        $previousCookie = config('session.cookie');
        $baseCachePrefix = config('cache.prefix');
        $request = Request::create('https://admin.platform.test/api/platform/session');

        $response = app(ResolveTenant::class)->handle($request, function (Request $request) use ($baseCachePrefix, $previousCookie) {
            $this->assertSame('tenant_registry', DB::getDefaultConnection());
            $this->assertTrue($request->attributes->get('platform_admin_host'));
            $this->assertSame('tenant_registry', config('session.connection'));
            $this->assertSame($previousCookie.'-platform-admin', config('session.cookie'));
            $this->assertSame($baseCachePrefix.'platform-admin-', config('cache.prefix'));

            return response('admin');
        });

        $this->assertSame('admin', $response->getContent());
    }

    public function test_nested_subdomains_are_not_treated_as_tenant_slugs(): void
    {
        $request = Request::create('https://nested.clinica-a.platform.test/api/session');

        $response = app(ResolveTenant::class)->handle($request, function () {
            $this->fail('A nested subdomain must not be handled as a tenant slug.');
        });

        $this->assertSame(404, $response->getStatusCode());
    }

    public function test_inactive_tenants_cannot_select_a_database(): void
    {
        Tenant::create([
            'name' => 'Desativada',
            'slug' => 'desativada',
            'database_name' => 'tenant_desativada',
            'database_username' => 'tenant_disabled',
            'database_password' => 'secret',
            'is_active' => false,
        ]);

        $request = Request::create('https://desativada.platform.test/api/session');
        $response = app(ResolveTenant::class)->handle($request, function () {
            $this->fail('An inactive tenant must not be handled.');
        });

        $this->assertSame(404, $response->getStatusCode());
    }

    public function test_requests_for_two_subdomains_read_from_two_separate_databases(): void
    {
        config([
            'database.connections.mysql.driver' => 'sqlite',
            'database.connections.mysql.database' => ':memory:',
        ]);

        foreach (['clinica-a', 'clinica-b'] as $slug) {
            $path = tempnam(sys_get_temp_dir(), 'gacc-tenant-');
            $this->tenantDatabaseFiles[] = $path;

            $pdo = new PDO('sqlite:'.$path);
            $pdo->exec('CREATE TABLE tenant_marker (value TEXT NOT NULL)');
            $statement = $pdo->prepare('INSERT INTO tenant_marker (value) VALUES (?)');
            $statement->execute([$slug]);
            $pdo = null;

            Tenant::create([
                'name' => $slug,
                'slug' => $slug,
                'database_name' => $path,
                'database_username' => 'unused',
                'database_password' => 'unused',
                'is_active' => true,
            ]);
        }

        $baseCachePrefix = config('cache.prefix');

        foreach (['clinica-a', 'clinica-b'] as $slug) {
            $request = Request::create("https://{$slug}.platform.test/api/session");
            $response = app(ResolveTenant::class)->handle($request, function () use ($baseCachePrefix, $slug) {
                $this->assertSame($baseCachePrefix.'tenant-'.$slug.'-', config('cache.prefix'));

                return response(DB::table('tenant_marker')->value('value'));
            });

            $this->assertSame($slug, $response->getContent());
        }
    }
}
