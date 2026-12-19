<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\TenantInvitation;
use App\Models\User;
use App\Services\TenantMasterSetup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class TenantMasterSetupTest extends TestCase
{
    use RefreshDatabase;

    public function test_local_master_can_log_in_with_the_configured_password(): void
    {
        $this->app['env'] = 'local';
        config(['tenancy.local_master_password' => 'local-test-password']);
        $tenant = new Tenant([
            'provisioning_master_name' => 'Master',
            'provisioning_master_email' => 'master@example.test',
        ]);

        $setup = app(TenantMasterSetup::class);
        $this->assertTrue($setup->prepare($tenant));
        $this->assertTrue($setup->prepare($tenant));
        $this->assertSame(1, User::query()->where('email', 'master@example.test')->count());
        $this->app['env'] = 'testing';
        $this->postJson('/api/session', [
            'email' => 'master@example.test',
            'password' => 'local-test-password',
        ])->assertOk()
            ->assertJsonPath('user.role', 'master')
            ->assertJsonPath('user.must_change_password', false);
    }

    public function test_local_setup_does_not_replace_an_existing_masters_password(): void
    {
        $this->app['env'] = 'local';
        config(['tenancy.local_master_password' => 'local-test-password']);
        $master = User::factory()->create(['email' => 'master@example.test', 'password' => 'existing-password']);
        $master->forceFill(['role' => 'master'])->save();
        $tenant = new Tenant(['provisioning_master_email' => $master->email]);

        try {
            app(TenantMasterSetup::class)->prepare($tenant);
            $this->fail('Existing passwords must not be overwritten.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('senha não foi alterada', $exception->getMessage());
        }

        $this->assertTrue(Hash::check('existing-password', $master->fresh()->password));
    }

    public function test_local_retry_sets_the_password_for_an_unaccepted_invitation(): void
    {
        $this->app['env'] = 'local';
        config(['tenancy.local_master_password' => 'local-test-password']);
        $master = User::factory()->create(['email' => 'master@example.test']);
        $master->forceFill(['role' => 'master', 'must_change_password' => true])->save();
        $invitation = TenantInvitation::create([
            'email' => $master->email,
            'token_hash' => hash('sha256', 'test-token'),
            'expires_at' => now()->addDay(),
        ]);
        $tenant = new Tenant(['provisioning_master_email' => $master->email]);

        $this->assertTrue(app(TenantMasterSetup::class)->prepare($tenant));
        $this->assertTrue(Hash::check('local-test-password', $master->fresh()->password));
        $this->assertFalse($master->fresh()->must_change_password);
        $this->assertNotNull($invitation->fresh()->used_at);
    }

    public function test_non_local_environments_keep_the_invitation_flow(): void
    {
        $this->app['env'] = 'production';
        config(['tenancy.local_master_password' => 'local-test-password']);
        $tenant = new Tenant([
            'provisioning_master_name' => 'Master',
            'provisioning_master_email' => 'master@example.test',
        ]);

        $this->assertFalse(app(TenantMasterSetup::class)->prepare($tenant));
        $master = User::query()->where('email', 'master@example.test')->firstOrFail();
        $this->assertTrue($master->must_change_password);
        $this->assertFalse(Hash::check('local-test-password', $master->password));
    }
}
