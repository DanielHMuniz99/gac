<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Insurance;
use App\Models\Patient;
use App\Models\Service;
use App\Models\TherapistAvailability;
use App\Models\TherapistInsurance;
use App\Models\TherapistReturnAvailability;
use App\Models\TherapistService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppointmentReturnTest extends TestCase
{
    use RefreshDatabase;

    public function test_eligible_free_return_combines_weekly_and_date_specific_windows_and_records_type(): void
    {
        [$master, $therapist, $patient, $service, $insurance] = $this->makeContext();
        $date = now()->addDays(10)->startOfDay();
        $link = TherapistInsurance::create([
            'therapist_id' => $therapist->id, 'insurance_id' => $insurance->id,
            'is_active' => true, 'free_return' => true, 'return_days' => 30,
        ]);
        TherapistAvailability::create([
            'therapist_id' => $therapist->id, 'day_of_week' => $date->dayOfWeek,
            'starts_at' => '09:00', 'ends_at' => '17:00',
        ]);
        $this->previousAppointment($therapist, $patient, $service, $insurance, $date->copy()->subDays(10));
        TherapistReturnAvailability::create([
            'therapist_insurance_id' => $link->id, 'day_of_week' => $date->dayOfWeek,
            'starts_at' => '10:00', 'ends_at' => '11:00', 'is_active' => true,
        ]);
        TherapistReturnAvailability::create([
            'therapist_insurance_id' => $link->id, 'specific_date' => $date->toDateString(),
            'starts_at' => '13:00', 'ends_at' => '14:00', 'is_active' => true,
        ]);
        $this->actingAs($master);
        $query = http_build_query([
            'therapist_uid' => $therapist->uid, 'patient_uid' => $patient->uid,
            'service_uid' => $service->uid, 'insurance_uid' => $insurance->uid, 'date' => $date->toDateString(),
        ]);

        $this->getJson("/api/availability/slots?$query")->assertOk()->assertJsonPath('appointment_type', 'return')
            ->assertJsonCount(2, 'slots')->assertJsonPath('slots.0.starts_at', '10:00')->assertJsonPath('slots.1.starts_at', '13:00');
        $this->postJson('/api/appointments', [
            'patient_uid' => $patient->uid, 'therapist_uid' => $therapist->uid,
            'service_uid' => $service->uid, 'insurance_uid' => $insurance->uid,
            'date' => $date->toDateString(), 'starts_at' => '13:00',
        ])->assertCreated()->assertJsonPath('appointment.appointment_type', 'return');
        $this->assertDatabaseHas('appointments', ['appointment_type' => 'return']);
        $this->assertDatabaseCount('appointment_charges', 0);
    }

    public function test_missing_matching_return_window_falls_back_to_regular_availability(): void
    {
        [$master, $therapist, $patient, $service, $insurance] = $this->makeContext();
        $date = now()->addDays(12)->startOfDay();
        $link = TherapistInsurance::create([
            'therapist_id' => $therapist->id, 'insurance_id' => $insurance->id,
            'is_active' => true, 'free_return' => true, 'return_days' => 30,
        ]);
        TherapistAvailability::create([
            'therapist_id' => $therapist->id, 'day_of_week' => $date->dayOfWeek,
            'starts_at' => '09:00', 'ends_at' => '10:00',
        ]);
        $this->previousAppointment($therapist, $patient, $service, $insurance, $date->copy()->subDays(11));
        TherapistReturnAvailability::create([
            'therapist_insurance_id' => $link->id, 'specific_date' => $date->copy()->addDay()->toDateString(),
            'starts_at' => '14:00', 'ends_at' => '15:00', 'is_active' => true,
        ]);
        $this->actingAs($master);
        $this->getJson('/api/availability/slots?'.http_build_query([
            'therapist_uid' => $therapist->uid, 'patient_uid' => $patient->uid,
            'service_uid' => $service->uid, 'insurance_uid' => $insurance->uid, 'date' => $date->toDateString(),
        ]))->assertOk()->assertJsonPath('appointment_type', 'return')->assertJsonCount(1, 'slots')
            ->assertJsonPath('slots.0.starts_at', '09:00');
    }

    private function makeContext(): array
    {
        $master = User::factory()->create(['role' => 'master', 'is_active' => true]);
        $therapist = User::factory()->create(['role' => 'therapist', 'is_active' => true]);
        $patient = Patient::create(['name' => 'Paciente A', 'birth_date' => '1990-01-01']);
        $service = Service::create(['name' => 'Sessão', 'duration_minutes' => 60, 'price' => 120]);
        TherapistService::create(['therapist_id' => $therapist->id, 'service_id' => $service->id, 'is_active' => true]);
        $insurance = Insurance::create(['name' => 'Plano A']);
        return [$master, $therapist, $patient, $service, $insurance];
    }

    private function previousAppointment(User $therapist, Patient $patient, Service $service, Insurance $insurance, $date): void
    {
        Appointment::create([
            'patient_id' => $patient->id, 'therapist_id' => $therapist->id,
            'service_id' => $service->id, 'insurance_id' => $insurance->id,
            'starts_at' => $date->setTime(9, 0), 'ends_at' => $date->setTime(10, 0),
            'status' => 'completed', 'appointment_type' => 'consultation',
        ]);
    }
}
