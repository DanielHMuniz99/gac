<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureTenantHost;
use App\Models\Tenant;
use App\Models\TenantBusinessHour;
use App\Models\TenantScheduleSetting;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class TenantBusinessHoursTest extends TestCase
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
            'name' => 'Clínica A', 'slug' => 'clinica-a', 'database_name' => 'tenant_a',
            'database_username' => 'tenant_a', 'database_password' => 'unused', 'is_active' => true,
        ]);
        $this->app->instance(EnsureTenantHost::class, new class($this->tenant)
        {
            public function __construct(private Tenant $tenant) {}

            public function handle(Request $request, Closure $next)
            {
                $request->attributes->set('tenant', $this->tenant);
                return $next($request);
            }
        });
    }

    public function test_master_can_save_multiple_business_hour_ranges_and_toggle_restriction(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'master', 'is_active' => true, 'must_change_password' => false]));
        $this->getJson('/api/settings/business-hours')->assertOk()
            ->assertJsonPath('restrict_to_business_hours', false)->assertJsonCount(0, 'hours');

        $this->putJson('/api/settings/business-hours', [
            'restrict_to_business_hours' => true,
            'hours' => [
                ['day_of_week' => 1, 'starts_at' => '08:00', 'ends_at' => '12:00'],
                ['day_of_week' => 1, 'starts_at' => '13:00', 'ends_at' => '17:00'],
                ['day_of_week' => 2, 'starts_at' => '09:00', 'ends_at' => '16:00'],
            ],
        ])->assertOk()->assertJsonPath('restrict_to_business_hours', true)->assertJsonCount(3, 'hours');

        $this->assertSame(3, TenantBusinessHour::where('tenant_id', $this->tenant->id)->count());
        $this->assertTrue(TenantScheduleSetting::find($this->tenant->id)->restrict_to_business_hours);
    }

    public function test_overlapping_and_invalid_ranges_are_rejected_without_replacing_saved_hours(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'master', 'is_active' => true, 'must_change_password' => false]));
        $this->putJson('/api/settings/business-hours', [
            'restrict_to_business_hours' => true,
            'hours' => [['day_of_week' => 1, 'starts_at' => '08:00', 'ends_at' => '12:00']],
        ])->assertOk();

        $this->putJson('/api/settings/business-hours', [
            'restrict_to_business_hours' => false,
            'hours' => [
                ['day_of_week' => 1, 'starts_at' => '08:00', 'ends_at' => '12:00'],
                ['day_of_week' => 1, 'starts_at' => '11:30', 'ends_at' => '14:00'],
            ],
        ])->assertUnprocessable();
        $this->putJson('/api/settings/business-hours', [
            'restrict_to_business_hours' => false,
            'hours' => [['day_of_week' => 7, 'starts_at' => '13:00', 'ends_at' => '12:00']],
        ])->assertUnprocessable();
        $this->assertSame(1, TenantBusinessHour::where('tenant_id', $this->tenant->id)->count());
        $this->assertTrue(TenantScheduleSetting::find($this->tenant->id)->restrict_to_business_hours);
    }

    public function test_only_master_can_change_business_hours(): void
    {
        $payload = ['restrict_to_business_hours' => true, 'hours' => []];
        $this->getJson('/api/settings/business-hours')->assertUnauthorized();
        $this->actingAs(User::factory()->create(['role' => 'therapist', 'is_active' => true]));
        $this->getJson('/api/settings/business-hours')->assertForbidden();
        $this->putJson('/api/settings/business-hours', $payload)->assertForbidden();
    }
}
