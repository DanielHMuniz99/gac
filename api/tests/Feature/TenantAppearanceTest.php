<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureTenantHost;
use App\Models\Tenant;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class TenantAppearanceTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('migrate', [
            '--database' => 'tenant_registry',
            '--path' => 'database/migrations/tenant_registry',
        ])->assertExitCode(0);

        $this->tenant = Tenant::create([
            'name' => 'Clínica A',
            'slug' => 'clinica-a',
            'database_name' => 'tenant_a',
            'database_username' => 'tenant_a',
            'database_password' => 'unused',
            'is_active' => true,
        ]);
        $this->selectTenant($this->tenant);
    }

    private function selectTenant(Tenant $tenant): void
    {
        $this->app->instance(EnsureTenantHost::class, new class($tenant)
        {
            public function __construct(private Tenant $tenant) {}

            public function handle(Request $request, Closure $next)
            {
                $request->attributes->set('tenant', $this->tenant);

                return $next($request);
            }
        });
    }

    public function test_only_active_masters_with_changed_passwords_can_update_appearance(): void
    {
        $this->postJson('/api/settings/appearance', [])->assertUnauthorized();
        $this->actingAs(User::factory()->create(['role' => 'therapist', 'is_active' => true]))
            ->postJson('/api/settings/appearance', [])->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'master', 'is_active' => false]))
            ->postJson('/api/settings/appearance', [])->assertUnauthorized();
        $this->actingAs(User::factory()->create(['role' => 'master', 'is_active' => true, 'must_change_password' => true]))
            ->postJson('/api/settings/appearance', [])->assertForbidden()->assertJsonPath('code', 'password_change_required');
        $this->assertDatabaseCount('tenant_appearances', 0, 'tenant_registry');
    }

    public function test_master_can_update_replace_and_remove_logo_without_affecting_another_tenant(): void
    {
        $other = Tenant::create([
            'name' => 'Clínica B', 'slug' => 'clinica-b', 'database_name' => 'tenant_b',
            'database_username' => 'tenant_b', 'database_password' => 'unused', 'is_active' => true,
        ]);
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/lFcAAAAASUVORK5CYII=', true);
        $this->actingAs(User::factory()->create(['role' => 'master', 'is_active' => true, 'must_change_password' => false]));

        $this->postJson('/api/settings/appearance', [
            'browser_title' => 'Minha clínica', 'primary_color' => '#123456',
            'login_message' => 'Bem-vindos!', 'logo' => UploadedFile::fake()->createWithContent('logo.png', $png),
        ])->assertOk()->assertJsonPath('appearance.logo_url', '/api/tenant/logo');
        $this->getJson('/api/tenant')->assertOk()->assertJsonPath('appearance.browser_title', 'Minha clínica')
            ->assertJsonPath('appearance.primary_color', '#123456')->assertJsonPath('appearance.login_message', 'Bem-vindos!');
        $this->get('/api/tenant/logo')->assertOk()->assertHeader('Content-Type', 'image/png')->assertSee($png, false);

        $this->selectTenant($other);
        $this->getJson('/api/tenant')->assertOk()->assertJsonPath('appearance.primary_color', null);
        $this->get('/api/tenant/logo')->assertNotFound();

        $this->selectTenant($this->tenant);
        $this->postJson('/api/settings/appearance', [
            'logo' => UploadedFile::fake()->createWithContent('replacement.png', $png),
        ])->assertOk()->assertJsonPath('appearance.logo_url', '/api/tenant/logo');
        $this->postJson('/api/settings/appearance', ['remove_logo' => true])
            ->assertOk()->assertJsonPath('appearance.logo_url', null);
        $this->get('/api/tenant/logo')->assertNotFound();
    }

    public function test_invalid_settings_and_non_image_uploads_are_rejected(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'master', 'is_active' => true, 'must_change_password' => false]));
        $this->postJson('/api/settings/appearance', [
            'browser_title' => str_repeat('a', 101), 'primary_color' => 'red',
            'login_message' => str_repeat('a', 256),
            'logo' => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'),
        ])->assertUnprocessable()->assertJsonValidationErrors(['browser_title', 'primary_color', 'login_message', 'logo']);
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/lFcAAAAASUVORK5CYII=', true);
        $this->postJson('/api/settings/appearance', [
            'logo' => UploadedFile::fake()->createWithContent('large.png', $png.str_repeat('x', 1024 * 1024)),
        ])->assertUnprocessable()->assertJsonValidationErrors('logo');
        $this->assertDatabaseCount('tenant_appearances', 0, 'tenant_registry');
    }
}
