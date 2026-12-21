<?php

namespace Tests\Feature;

use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PatientTest extends TestCase
{
    use RefreshDatabase;

    private function master(array $attributes = []): User
    {
        return User::factory()->create(['role' => 'master', 'is_active' => true, ...$attributes]);
    }

    public function test_master_can_create_and_list_patients(): void
    {
        $this->actingAs($this->master());

        $this->postJson('/api/patients', [
            'name' => 'Paciente', 'birth_date' => '2015-04-20', 'guardian_name' => 'Responsável',
            'phone' => '11999999999', 'email' => 'resp@example.com',
        ])->assertCreated()->assertJsonPath('patient.birth_date', '2015-04-20');

        $this->postJson('/api/patients', ['name' => 'Ana', 'birth_date' => '2010-01-01'])->assertCreated();
        $this->getJson('/api/patients')->assertOk()
            ->assertJsonCount(2, 'patients')
            ->assertJsonPath('patients.0.name', 'Ana');
    }

    public function test_patients_are_restricted_to_active_masters_with_updated_passwords(): void
    {
        $this->getJson('/api/patients')->assertUnauthorized();
        $this->actingAs(User::factory()->create(['role' => 'therapist', 'is_active' => true]));
        $this->getJson('/api/patients')->assertOk();
        $this->postJson('/api/patients', [])->assertForbidden();
        $this->actingAs($this->master(['must_change_password' => true]));
        $this->getJson('/api/patients')->assertForbidden()->assertJsonPath('code', 'password_change_required');
        $this->assertDatabaseCount('patients', 0);
    }

    public function test_patient_validation(): void
    {
        $this->actingAs($this->master());

        $this->postJson('/api/patients', [])->assertUnprocessable()->assertJsonValidationErrors(['name', 'birth_date']);
        $this->postJson('/api/patients', ['name' => 'X', 'birth_date' => now()->addDay()->toDateString()])
            ->assertUnprocessable()->assertJsonValidationErrors('birth_date');
        $this->postJson('/api/patients', ['name' => 'X', 'birth_date' => '2010-01-01', 'email' => 'invalid'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertSame(0, Patient::count());
    }

    public function test_master_can_view_and_reactivate_an_inactive_patient(): void
    {
        $patient = Patient::create(['name' => 'Ana', 'birth_date' => '2010-01-01']);
        $patient->is_active = false;
        $patient->save();
        $this->actingAs($this->master());
        $this->getJson("/api/patients/{$patient->uid}")->assertOk()->assertJsonPath('patient.is_active', false);
        $this->postJson("/api/patients/{$patient->uid}/reactivate")->assertOk()->assertJsonPath('patient.is_active', true);
        $this->assertDatabaseHas('patients', ['id' => $patient->id, 'is_active' => true]);
    }

    public function test_only_masters_can_reactivate_inactive_patients(): void
    {
        $patient = Patient::create(['name' => 'Ana', 'birth_date' => '2010-01-01']);
        $patient->is_active = false;
        $patient->save();
        $this->postJson("/api/patients/{$patient->uid}/reactivate")->assertUnauthorized();
        $this->actingAs(User::factory()->create(['role' => 'therapist', 'is_active' => true]));
        $this->postJson("/api/patients/{$patient->uid}/reactivate")->assertForbidden();
        $this->assertFalse($patient->fresh()->is_active);
    }
}
