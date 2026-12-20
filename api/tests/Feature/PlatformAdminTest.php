<?php

namespace Tests\Feature;

use App\Jobs\ProvisionTenant;
use App\Jobs\RecordAuditEvent;
use App\Models\PlatformAdmin;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PlatformAdminTest extends TestCase
{
    use RefreshDatabase;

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
    }

    public function test_platform_admin_can_log_in_and_create_a_tenant_that_is_queued_for_provisioning(): void
    {
        PlatformAdmin::create([
            'name' => 'Platform Admin',
            'email' => 'owner@example.test',
            'password' => 'a-strong-password',
        ]);

        Queue::fake();
        $this->postJson('http://admin.platform.test/api/platform/session', [
            'email' => 'owner@example.test',
            'password' => 'a-strong-password',
        ])
            ->assertOk()
            ->assertJsonPath('admin.email', 'owner@example.test');

        $this->postJson('http://admin.platform.test/api/platform/tenants', [
            'name' => 'Clínica Exemplo',
            'slug' => 'clinica-exemplo',
            'master_name' => 'Pessoa Master',
            'master_email' => 'master@example.test',
        ])->assertAccepted()
            ->assertJsonPath('tenant.status', 'provisioning')
            ->assertJsonMissingPath('tenant.database_password');

        $tenant = Tenant::query()->where('slug', 'clinica-exemplo')->firstOrFail();
        $this->assertSame('tenant_clinica_exemplo_'.substr(hash('sha256', 'clinica-exemplo'), 0, 12), $tenant->database_name);
        $this->assertFalse($tenant->is_active);
        Queue::assertPushed(ProvisionTenant::class, fn (ProvisionTenant $job): bool => $job->tenantId === $tenant->id);

        $this->getJson('http://clinica-exemplo.platform.test/api/platform/tenants')
            ->assertNotFound();
    }

    public function test_platform_administration_is_not_available_on_tenant_hosts(): void
    {
        $this->getJson('http://admin.platform.test/api/platform/tenants')
            ->assertUnauthorized();

        $this->postJson('http://clinica.platform.test/api/platform/session', [
            'email' => 'owner@example.test',
            'password' => 'irrelevant',
        ])
            ->assertNotFound();
    }

    public function test_platform_actions_record_the_administrator_and_target_tenant(): void
    {
        config(['audit.enabled' => true]);
        Queue::fake();
        $admin = PlatformAdmin::create([
            'name' => 'Admin', 'email' => 'owner@example.test', 'password' => 'a-strong-password',
        ]);
        $this->postJson('http://admin.platform.test/api/platform/session', [
            'email' => 'owner@example.test', 'password' => 'a-strong-password',
        ])->assertOk();
        $response = $this->postJson('http://admin.platform.test/api/platform/tenants', [
            'name' => 'Empresa', 'slug' => 'empresa', 'master_name' => 'Master', 'master_email' => 'master@example.test',
        ])->assertAccepted();

        Queue::assertPushed(RecordAuditEvent::class, fn (RecordAuditEvent $job): bool => $job->event['scope'] === 'platform'
            && $job->event['actor_type'] === 'platform_admin'
            && $job->event['actor_id'] === $admin->id
            && $job->event['target_tenant_id'] === $response->json('tenant.id')
            && $job->event['route'] === 'api/platform/tenants');
    }
}
