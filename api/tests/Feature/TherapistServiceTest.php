<?php

namespace Tests\Feature;

use App\Models\Service;
use App\Models\TherapistService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TherapistServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_master_can_replace_professional_service_links_and_active_users_can_read_them(): void
    {
        $master = User::factory()->create(['role' => 'master', 'is_active' => true]);
        $therapist = User::factory()->create(['role' => 'therapist', 'is_active' => true]);
        $service = Service::create(['name' => 'Sessão', 'duration_minutes' => 60]);
        $inactive = Service::create(['name' => 'Desativado', 'duration_minutes' => 30]);
        $inactive->is_active = false;
        $inactive->save();
        $url = "/api/therapists/{$therapist->uid}/services";

        $this->actingAs($master)->putJson($url, ['service_uids' => [$service->uid]])->assertOk()
            ->assertJsonPath('service_uids.0', $service->uid)->assertJsonCount(2, 'services');
        $this->putJson($url, ['service_uids' => [$inactive->uid]])->assertUnprocessable();
        $this->assertSame(1, TherapistService::count());

        $this->putJson($url, ['service_uids' => []])->assertOk()->assertJsonCount(0, 'service_uids');
        $this->assertDatabaseCount('therapist_services', 0);
        $this->actingAs(User::factory()->create(['role' => 'therapist', 'is_active' => true]));
        $this->getJson($url)->assertOk();
        $this->putJson($url, ['service_uids' => [$service->uid]])->assertForbidden();
    }
}
