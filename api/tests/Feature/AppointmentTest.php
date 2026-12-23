<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Patient;
use App\Models\Service;
use App\Models\TherapistAvailability;
use App\Models\TherapistService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppointmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_master_can_book_an_available_slot_and_the_slot_becomes_occupied(): void
    {
        $master = User::factory()->create(['role' => 'master', 'is_active' => true]);
        $therapist = User::factory()->create(['role' => 'therapist', 'is_active' => true]);
        $patient = Patient::create(['name' => 'Paciente A', 'birth_date' => '1990-01-01']);
        $service = Service::create(['name' => 'Sessão', 'duration_minutes' => 60]);
        TherapistService::create(['therapist_id' => $therapist->id, 'service_id' => $service->id, 'is_active' => true]);
        $date = now()->addDays(3)->startOfDay();
        TherapistAvailability::create([
            'therapist_id' => $therapist->id, 'day_of_week' => $date->dayOfWeek,
            'starts_at' => '09:00', 'ends_at' => '11:00',
        ]);
        $this->actingAs($master);
        $payload = [
            'patient_uid' => $patient->uid, 'therapist_uid' => $therapist->uid,
            'service_uid' => $service->uid, 'date' => $date->toDateString(), 'starts_at' => '09:00',
            'notes' => 'Primeira consulta',
        ];

        $this->postJson('/api/appointments', $payload)->assertCreated()
            ->assertJsonPath('appointment.status', 'pending')
            ->assertJsonPath('appointment.starts_at', $date->toDateString().' 09:00');
        $this->assertDatabaseCount('appointments', 1);
        $this->getJson('/api/appointments?'.http_build_query(['date' => $date->toDateString()]))
            ->assertOk()->assertJsonCount(1, 'appointments')->assertJsonPath('appointments.0.patient.name', 'Paciente A');
        $this->getJson('/api/availability/slots?'.http_build_query([
            'patient_uid' => $patient->uid, 'therapist_uid' => $therapist->uid,
            'service_uid' => $service->uid, 'date' => $date->toDateString(),
        ]))->assertOk()->assertJsonPath('slots.0.starts_at', '10:00')->assertJsonCount(1, 'slots');
        $this->postJson('/api/appointments', $payload)->assertUnprocessable();
        $this->assertSame(1, Appointment::count());

        $appointment = Appointment::firstOrFail();
        $this->patchJson("/api/appointments/{$appointment->uid}/status", ['status' => 'confirmed'])->assertOk()
            ->assertJsonPath('appointment.status', 'confirmed');
        $this->patchJson("/api/appointments/{$appointment->uid}/status", ['status' => 'in_progress'])->assertUnprocessable();
        $this->patchJson("/api/appointments/{$appointment->uid}/status", ['status' => 'cancelled'])->assertOk()
            ->assertJsonPath('appointment.status', 'cancelled');
        $this->getJson('/api/availability/slots?'.http_build_query([
            'therapist_uid' => $therapist->uid, 'service_uid' => $service->uid,
            'date' => $date->toDateString(),
        ]))->assertOk()->assertJsonCount(7, 'slots');
    }

    public function test_booking_rejects_inactive_patients_and_times_that_are_no_longer_free(): void
    {
        $master = User::factory()->create(['role' => 'master', 'is_active' => true]);
        $therapist = User::factory()->create(['role' => 'therapist', 'is_active' => true]);
        $patient = Patient::create(['name' => 'Paciente A', 'birth_date' => '1990-01-01']);
        $service = Service::create(['name' => 'Sessão', 'duration_minutes' => 60]);
        TherapistService::create(['therapist_id' => $therapist->id, 'service_id' => $service->id, 'is_active' => true]);
        $date = now()->addDays(4)->startOfDay();
        TherapistAvailability::create([
            'therapist_id' => $therapist->id, 'day_of_week' => $date->dayOfWeek,
            'starts_at' => '09:00', 'ends_at' => '11:00',
        ]);
        $this->actingAs($master);
        $payload = [
            'patient_uid' => $patient->uid, 'therapist_uid' => $therapist->uid,
            'service_uid' => $service->uid, 'date' => $date->toDateString(), 'starts_at' => '09:05',
        ];
        $this->postJson('/api/appointments', $payload)->assertUnprocessable();
        $patient->is_active = false;
        $patient->save();
        $payload['starts_at'] = '09:00';
        $this->postJson('/api/appointments', $payload)->assertUnprocessable();
        $this->assertDatabaseCount('appointments', 0);
    }

    public function test_only_active_authenticated_users_can_create_appointments(): void
    {
        $this->postJson('/api/appointments', [])->assertUnauthorized();
        $this->actingAs(User::factory()->create(['role' => 'therapist', 'is_active' => true]))
            ->postJson('/api/appointments', [])->assertUnprocessable();
        $this->actingAs(User::factory()->create(['role' => 'master', 'is_active' => false]))
            ->postJson('/api/appointments', [])->assertUnauthorized();
    }

    public function test_calendar_range_includes_both_boundary_days_and_rejects_invalid_ranges(): void
    {
        $master = User::factory()->create(['role' => 'master', 'is_active' => true]);
        foreach (['2026-01-31 23:59', '2026-02-01 00:00', '2026-02-10 12:00', '2026-02-11 23:59', '2026-02-12 00:00'] as $start) {
            Appointment::create([
                'created_by' => $master->id, 'starts_at' => $start, 'ends_at' => $start,
                'appointment_type' => 'event', 'event_title' => $start, 'visibility' => 'public',
            ]);
        }

        $this->actingAs($master)->getJson('/api/appointments?from=2026-02-01&to=2026-02-11')
            ->assertOk()->assertJsonCount(3, 'appointments')
            ->assertJsonPath('appointments.0.event_title', '2026-02-01 00:00')
            ->assertJsonPath('appointments.2.event_title', '2026-02-11 23:59');
        $this->getJson('/api/appointments?from=2026-01-01&to=2026-02-11')->assertOk();
        $this->getJson('/api/appointments?from=2026-01-01&to=2026-02-12')->assertUnprocessable();
        $this->getJson('/api/appointments?from=2026-02-11&to=2026-02-01')->assertUnprocessable();
        $this->getJson('/api/appointments?from=2026-02-01')->assertUnprocessable();
        $this->getJson('/api/appointments?date=2026-02-01&from=2026-02-01&to=2026-02-02')->assertUnprocessable();
    }

    public function test_calendar_range_respects_visibility_and_my_appointments_scope(): void
    {
        $therapist = User::factory()->create(['role' => 'therapist', 'is_active' => true]);
        $other = User::factory()->create(['role' => 'therapist', 'is_active' => true]);
        $create = function (string $title, string $visibility, User $creator): Appointment {
            return Appointment::create([
                'created_by' => $creator->id, 'starts_at' => '2026-02-02 09:00', 'ends_at' => '2026-02-02 10:00',
                'appointment_type' => 'event', 'event_title' => $title, 'visibility' => $visibility,
            ]);
        };
        $create('Público', 'public', $other);
        $create('Privado de outra pessoa', 'private', $other);
        $create('Privado criado por mim', 'private', $therapist);
        $participating = $create('Privado com minha participação', 'private', $other);
        $participating->participants()->attach($therapist);

        $this->actingAs($therapist)->getJson('/api/appointments?from=2026-02-01&to=2026-02-28&scope=all')
            ->assertOk()->assertJsonCount(3, 'appointments')
            ->assertJsonFragment(['event_title' => 'Público'])
            ->assertJsonFragment(['event_title' => 'Privado criado por mim'])
            ->assertJsonFragment(['event_title' => 'Privado com minha participação'])
            ->assertJsonMissing(['event_title' => 'Privado de outra pessoa']);
        $this->getJson('/api/appointments?from=2026-02-01&to=2026-02-28&scope=mine')
            ->assertOk()->assertJsonCount(1, 'appointments')
            ->assertJsonPath('appointments.0.event_title', 'Privado com minha participação');
    }
}
