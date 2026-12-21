<?php

namespace Tests\Feature;

use App\Models\CareCycle;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CareCycleTest extends TestCase
{
    use RefreshDatabase;

    private function therapist(): User
    {
        return User::factory()->create(['role' => 'therapist', 'is_active' => true]);
    }

    private function patient(): Patient
    {
        return Patient::create(['name' => 'Ana', 'birth_date' => '2012-03-04'])->refresh();
    }

    public function test_starting_creates_a_single_cycle_shared_between_therapists(): void
    {
        $patient = $this->patient();
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $patient->uid);

        $this->actingAs($this->therapist());
        $uid = $this->postJson("/api/patients/{$patient->uid}/cycle")
            ->assertCreated()->assertJsonPath('cycle.patient.name', 'Ana')->json('cycle.uid');

        $this->actingAs($this->therapist());
        $this->postJson("/api/patients/{$patient->uid}/cycle")->assertOk()->assertJsonPath('cycle.uid', $uid);
        $this->getJson("/api/cycles/{$uid}")->assertOk()->assertJsonPath('cycle.patient.uid', $patient->uid);

        $this->assertSame(1, CareCycle::count());
    }

    public function test_unknown_inactive_or_unauthenticated_requests_are_rejected(): void
    {
        $patient = $this->patient();
        $this->postJson("/api/patients/{$patient->uid}/cycle")->assertUnauthorized();

        $this->actingAs($this->therapist());
        $this->postJson('/api/patients/'.str_repeat('a', 32).'/cycle')->assertNotFound();
        $this->getJson('/api/cycles/'.str_repeat('a', 32))->assertNotFound();
        $patient->forceFill(['is_active' => false])->save();
        $this->postJson("/api/patients/{$patient->uid}/cycle")->assertNotFound();
        $this->assertSame(0, CareCycle::count());
    }

    public function test_cycle_can_save_and_clear_the_planned_intake_end(): void
    {
        $patient = $this->patient();
        $this->actingAs($this->therapist());
        $uid = $this->postJson("/api/patients/{$patient->uid}/cycle")->assertCreated()->json('cycle.uid');
        $this->putJson("/api/cycles/$uid/intake-plan", ['planned_intake_ends_at' => '2027-01-05T10:30'])
            ->assertOk()->assertJsonPath('cycle.planned_intake_ends_at', '2027-01-05T10:30');
        $this->putJson("/api/cycles/$uid/intake-plan", ['planned_intake_ends_at' => null])
            ->assertOk()->assertJsonPath('cycle.planned_intake_ends_at', null);
        $this->putJson("/api/cycles/$uid/intake-plan", ['planned_intake_ends_at' => 'invalid'])->assertUnprocessable();
    }
}
