<?php

namespace Tests\Feature;

use App\Models\Insurance;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InsuranceTest extends TestCase
{
    use RefreshDatabase;

    private function master(): User
    {
        return User::factory()->create(['role' => 'master', 'is_active' => true]);
    }

    public function test_master_can_create_and_list_insurances(): void
    {
        $this->actingAs($this->master());

        $this->postJson('/api/insurances', [
            'name' => 'Convênio Exemplo',
            'description' => 'Plano ambulatorial',
        ])->assertCreated()
            ->assertJsonPath('insurance.name', 'Convênio Exemplo')
            ->assertJsonPath('insurance.description', 'Plano ambulatorial')
            ->assertJsonMissingPath('insurance.id');

        $this->getJson('/api/insurances')->assertOk()
            ->assertJsonCount(1, 'insurances')
            ->assertJsonPath('insurances.0.name', 'Convênio Exemplo');
    }

    public function test_insurance_creation_requires_master_and_valid_unique_name(): void
    {
        $this->getJson('/api/insurances')->assertUnauthorized();
        $this->actingAs(User::factory()->create(['role' => 'therapist', 'is_active' => true]));
        $this->getJson('/api/insurances')->assertOk();
        $this->postJson('/api/insurances', [])->assertForbidden();

        $this->actingAs($this->master());
        $this->postJson('/api/insurances', [])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson('/api/insurances', ['name' => str_repeat('x', 256)])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson('/api/insurances', ['name' => 'Convênio A', 'description' => str_repeat('x', 1001)])
            ->assertUnprocessable()->assertJsonValidationErrors('description');
        $this->postJson('/api/insurances', ['name' => 'Convênio A'])->assertCreated();
        $this->postJson('/api/insurances', ['name' => 'Convênio A'])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->assertSame(1, Insurance::count());
    }
}
