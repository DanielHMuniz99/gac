<?php

namespace Tests\Feature;

use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_master_can_create_and_list_services(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'master', 'is_active' => true]));

        $this->postJson('/api/services', [
            'name' => 'Atendimento clínico',
            'duration_minutes' => 50,
            'price' => '150.00',
        ])->assertCreated()
            ->assertJsonPath('service.name', 'Atendimento clínico')
            ->assertJsonPath('service.duration_minutes', 50)
            ->assertJsonPath('service.price', '150.00')
            ->assertJsonPath('service.is_active', true)
            ->assertJsonMissingPath('service.id');

        $this->getJson('/api/services')->assertOk()
            ->assertJsonCount(1, 'services')
            ->assertJsonPath('services.0.name', 'Atendimento clínico');
    }

    public function test_service_creation_permissions_and_validation(): void
    {
        $this->getJson('/api/services')->assertUnauthorized();
        $this->actingAs(User::factory()->create(['role' => 'therapist', 'is_active' => true]));
        $this->getJson('/api/services')->assertOk();
        $this->postJson('/api/services', [])->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => 'master', 'is_active' => true]));
        $this->postJson('/api/services', [])->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'duration_minutes']);
        $this->postJson('/api/services', ['name' => 'Sessão', 'duration_minutes' => 0, 'price' => -1])
            ->assertUnprocessable()->assertJsonValidationErrors(['duration_minutes', 'price']);
        $this->postJson('/api/services', ['name' => 'Sessão', 'duration_minutes' => 50])->assertCreated();
        $this->postJson('/api/services', ['name' => 'Sessão', 'duration_minutes' => 60])
            ->assertUnprocessable()->assertJsonValidationErrors('name');

        $this->assertSame(1, Service::count());
    }
}
