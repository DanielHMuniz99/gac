<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Insurance;
use App\Models\CareCycle;
use App\Models\Patient;
use App\Models\Service;
use App\Models\TherapistAvailability;
use App\Models\TherapistAvailabilityBlock;
use App\Models\TherapistAvailabilityOpening;
use App\Models\TherapistInsurance;
use App\Models\TherapistInsuranceAvailability;
use App\Models\TherapistService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppointmentAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_slots_identify_occupied_periods_without_exposing_appointment_details(): void
    {
        $this->travelTo(now()->startOfYear()->setMonth(3)->setDay(10)->setTime(8, 0));
        $master = User::factory()->create(['role' => 'master', 'is_active' => true]);
        $therapist = User::factory()->create(['role' => 'therapist', 'is_active' => true]);
        $other = User::factory()->create(['role' => 'therapist', 'is_active' => true]);
        $patient = Patient::create(['name' => 'Paciente A', 'birth_date' => '1990-01-01']);
        $service = Service::create(['name' => 'Sessão', 'duration_minutes' => 60]);
        TherapistService::create(['therapist_id' => $therapist->id, 'service_id' => $service->id, 'is_active' => true]);
        $date = now()->addDay()->startOfDay();
        TherapistAvailability::create(['therapist_id' => $therapist->id, 'day_of_week' => $date->dayOfWeek, 'starts_at' => '09:00', 'ends_at' => '17:00']);
        $create = function (string $start, string $end, array $attributes = []) use ($master, $date): Appointment {
            return Appointment::create(array_merge([
                'created_by' => $master->id, 'starts_at' => $date->toDateString().' '.$start,
                'ends_at' => $date->toDateString().' '.$end, 'appointment_type' => 'event',
                'event_title' => 'Detalhe privado', 'visibility' => 'private', 'status' => 'confirmed',
            ], $attributes));
        };
        $create('09:00', '09:20', ['therapist_id' => $other->id, 'patient_id' => $patient->id]);
        $create('10:30', '11:30', ['therapist_id' => $therapist->id]);
        $participantEvent = $create('11:15', '12:00');
        $participantEvent->participants()->attach($therapist);
        $create('13:00', '14:00', ['therapist_id' => $therapist->id, 'status' => 'cancelled']);
        $create('14:00', '15:00', ['therapist_id' => $other->id]);
        $create('16:30', '18:00', ['therapist_id' => $therapist->id]);

        $response = $this->actingAs($master)->getJson('/api/availability/slots?'.http_build_query([
            'therapist_uid' => $therapist->uid, 'patient_uid' => $patient->uid,
            'service_uid' => $service->uid, 'date' => $date->toDateString(),
        ]))->assertOk()->assertJsonCount(3, 'occupied_intervals')
            ->assertJsonPath('occupied_intervals.0', ['starts_at' => '09:00', 'ends_at' => '09:20'])
            ->assertJsonPath('occupied_intervals.1', ['starts_at' => '10:30', 'ends_at' => '12:00'])
            ->assertJsonPath('occupied_intervals.2', ['starts_at' => '16:30', 'ends_at' => '17:00'])
            ->assertJsonMissing(['event_title' => 'Detalhe privado']);
        $starts = array_column($response->json('slots'), 'starts_at');
        $this->assertContains('09:20', $starts);
        $this->assertNotContains('09:40', $starts);
        $this->assertContains('12:00', $starts);
        $this->assertContains('13:00', $starts);
        $this->getJson('/api/availability/slots?'.http_build_query([
            'therapist_uid' => $therapist->uid, 'service_uid' => $service->uid, 'date' => $date->toDateString(),
        ]))->assertOk()->assertJsonCount(2, 'occupied_intervals')
            ->assertJsonPath('occupied_intervals.0', ['starts_at' => '10:30', 'ends_at' => '12:00'])
            ->assertJsonPath('slots.0.starts_at', '09:00');
    }

    public function test_fully_booked_period_is_returned_even_when_no_slots_are_available(): void
    {
        $this->travelTo(now()->startOfYear()->setMonth(3)->setDay(10)->setTime(8, 0));
        $master = User::factory()->create(['role' => 'master', 'is_active' => true]);
        $therapist = User::factory()->create(['role' => 'therapist', 'is_active' => true]);
        $date = now()->addDay()->startOfDay();
        TherapistAvailability::create(['therapist_id' => $therapist->id, 'day_of_week' => $date->dayOfWeek, 'starts_at' => '09:00', 'ends_at' => '12:00']);
        Appointment::create([
            'created_by' => $master->id, 'therapist_id' => $therapist->id,
            'starts_at' => $date->copy()->setTime(8, 0), 'ends_at' => $date->copy()->setTime(13, 0),
            'appointment_type' => 'event', 'event_title' => 'Reunião', 'visibility' => 'private', 'status' => 'pending',
        ]);
        $this->actingAs($master)->getJson('/api/availability/slots?'.http_build_query([
            'therapist_uid' => $therapist->uid, 'date' => $date->toDateString(),
        ]))->assertOk()->assertJsonCount(0, 'slots')
            ->assertJsonPath('occupied_intervals.0', ['starts_at' => '09:00', 'ends_at' => '12:00']);
    }

    public function test_occupied_intervals_are_clipped_at_day_boundaries(): void
    {
        $this->travelTo(now()->startOfYear()->setMonth(3)->setDay(10)->setTime(8, 0));
        $master = User::factory()->create(['role' => 'master', 'is_active' => true]);
        $therapist = User::factory()->create(['role' => 'therapist', 'is_active' => true]);
        $date = now()->addDay()->startOfDay();
        TherapistAvailability::create(['therapist_id' => $therapist->id, 'day_of_week' => $date->dayOfWeek, 'starts_at' => '00:00', 'ends_at' => '02:00']);
        Appointment::create([
            'created_by' => $master->id, 'therapist_id' => $therapist->id,
            'starts_at' => $date->copy()->subDay()->setTime(23, 0), 'ends_at' => $date->copy()->setTime(0, 30),
            'appointment_type' => 'event', 'event_title' => 'Reunião', 'visibility' => 'private', 'status' => 'confirmed',
        ]);
        $this->actingAs($master)->getJson('/api/availability/slots?'.http_build_query([
            'therapist_uid' => $therapist->uid, 'date' => $date->toDateString(),
        ]))->assertOk()->assertJsonPath('occupied_intervals.0', ['starts_at' => '00:00', 'ends_at' => '00:30'])
            ->assertJsonPath('slots.0.starts_at', '00:30');
    }

    public function test_service_without_active_professional_link_has_no_available_slots(): void
    {
        $master = User::factory()->create(['role' => 'master', 'is_active' => true]);
        $therapist = User::factory()->create(['role' => 'therapist', 'is_active' => true]);
        $service = Service::create(['name' => 'Sessão', 'duration_minutes' => 60]);
        $date = now()->addDays(2)->startOfDay();
        TherapistAvailability::create(['therapist_id' => $therapist->id, 'day_of_week' => $date->dayOfWeek, 'starts_at' => '09:00', 'ends_at' => '12:00']);
        $this->actingAs($master);
        $query = http_build_query(['therapist_uid' => $therapist->uid, 'service_uid' => $service->uid, 'date' => $date->toDateString()]);
        $this->getJson("/api/availability/slots?$query")->assertOk()->assertJsonCount(0, 'slots');
    }

    public function test_therapy_slots_start_after_the_cycle_planned_intake_end(): void
    {
        $master = User::factory()->create(['role' => 'master', 'is_active' => true]);
        $therapist = User::factory()->create(['role' => 'therapist', 'is_active' => true]);
        $patient = Patient::create(['name' => 'Paciente A', 'birth_date' => '1990-01-01']);
        $service = Service::create(['name' => 'Sessão', 'duration_minutes' => 60]);
        TherapistService::create(['therapist_id' => $therapist->id, 'service_id' => $service->id, 'is_active' => true]);
        $date = now()->addDays(2)->startOfDay();
        TherapistAvailability::create([
            'therapist_id' => $therapist->id, 'day_of_week' => $date->dayOfWeek,
            'starts_at' => '09:00', 'ends_at' => '12:00',
        ]);
        CareCycle::create([
            'patient_id' => $patient->id, 'opened_by' => $master->id,
            'planned_intake_ends_at' => $date->copy()->setTime(10, 30),
        ]);
        $this->actingAs($master);
        $this->getJson('/api/availability/slots?'.http_build_query([
            'patient_uid' => $patient->uid, 'therapist_uid' => $therapist->uid,
            'service_uid' => $service->uid, 'date' => $date->toDateString(),
        ]))->assertOk()->assertJsonPath('slots.0.starts_at', '10:40')->assertJsonCount(3, 'slots');
        $this->postJson('/api/appointments', [
            'patient_uid' => $patient->uid, 'therapist_uid' => $therapist->uid,
            'service_uid' => $service->uid, 'date' => $date->toDateString(), 'starts_at' => '10:30',
        ])->assertUnprocessable();
    }

    public function test_it_builds_slots_from_weekly_hours_and_openings_then_subtracts_blocks(): void
    {
        $master = User::factory()->create(['role' => 'master', 'is_active' => true]);
        $therapist = User::factory()->create(['role' => 'therapist', 'is_active' => true]);
        $service = Service::create(['name' => 'Sessão', 'duration_minutes' => 60]);
        TherapistService::create(['therapist_id' => $therapist->id, 'service_id' => $service->id, 'is_active' => true]);
        $date = now()->addDays(2)->startOfDay();
        TherapistAvailability::create([
            'therapist_id' => $therapist->id, 'day_of_week' => $date->dayOfWeek,
            'starts_at' => '09:00', 'ends_at' => '12:00',
        ]);
        TherapistAvailabilityOpening::create([
            'therapist_id' => $therapist->id, 'starts_on' => $date->toDateString(), 'ends_on' => $date->toDateString(),
            'starts_at' => '13:00', 'ends_at' => '15:00', 'slot_minutes' => 30,
        ]);
        TherapistAvailabilityBlock::create([
            'therapist_id' => $therapist->id,
            'starts_at' => $date->copy()->setTime(10, 0), 'ends_at' => $date->copy()->setTime(11, 0),
            'reason' => 'Ausência',
        ]);
        $this->actingAs($master);

        $this->getJson('/api/availability/slots?'.http_build_query([
            'therapist_uid' => $therapist->uid, 'service_uid' => $service->uid, 'date' => $date->toDateString(),
        ]))->assertOk()->assertJsonPath('duration_minutes', 60)
            ->assertJsonPath('slots.0.starts_at', '09:00')
            ->assertJsonPath('slots.0.ends_at', '10:00')
            ->assertJsonPath('slots.1.starts_at', '11:00')
            ->assertJsonPath('slots.2.starts_at', '13:00')
            ->assertJsonPath('slots.2.ends_at', '14:00');

        $this->getJson('/api/availability/days?'.http_build_query([
            'therapist_uid' => $therapist->uid,
            'from' => $date->copy()->subDay()->toDateString(),
            'to' => $date->copy()->addDay()->toDateString(),
            'service_uid' => $service->uid,
        ]))->assertOk()->assertJsonPath('available_dates.0', $date->toDateString())->assertJsonCount(1, 'available_dates');
    }

    public function test_insurance_ranges_intersect_provider_availability_and_missing_association_closes_day(): void
    {
        $master = User::factory()->create(['role' => 'master', 'is_active' => true]);
        $therapist = User::factory()->create(['role' => 'therapist', 'is_active' => true]);
        $service = Service::create(['name' => 'Sessão', 'duration_minutes' => 60]);
        TherapistService::create(['therapist_id' => $therapist->id, 'service_id' => $service->id, 'is_active' => true]);
        $insurance = Insurance::create(['name' => 'Plano A']);
        $date = now()->addDays(2)->startOfDay();
        TherapistAvailability::create([
            'therapist_id' => $therapist->id, 'day_of_week' => $date->dayOfWeek,
            'starts_at' => '09:00', 'ends_at' => '15:00',
        ]);
        $this->actingAs($master);
        $url = '/api/availability/slots?'.http_build_query([
            'therapist_uid' => $therapist->uid, 'service_uid' => $service->uid,
            'insurance_uid' => $insurance->uid, 'date' => $date->toDateString(),
        ]);
        $this->getJson($url)->assertOk()->assertJsonCount(0, 'slots');

        $link = TherapistInsurance::create(['therapist_id' => $therapist->id, 'insurance_id' => $insurance->id, 'is_active' => true]);
        TherapistInsuranceAvailability::create([
            'therapist_insurance_id' => $link->id, 'day_of_week' => $date->dayOfWeek,
            'starts_at' => '10:00', 'ends_at' => '12:00',
        ]);
        $this->getJson($url)->assertOk()->assertJsonCount(7, 'slots')
            ->assertJsonPath('slots.0.starts_at', '10:00')
            ->assertJsonPath('slots.6.starts_at', '11:00');
    }

    public function test_unselected_service_uses_default_duration_and_inactive_therapists_are_rejected(): void
    {
        $master = User::factory()->create(['role' => 'master', 'is_active' => true]);
        $therapist = User::factory()->create(['role' => 'therapist', 'is_active' => true]);
        $date = now()->addDays(2)->startOfDay();
        TherapistAvailability::create([
            'therapist_id' => $therapist->id, 'day_of_week' => $date->dayOfWeek,
            'starts_at' => '09:00', 'ends_at' => '10:00',
        ]);
        $this->actingAs($master);
        $this->getJson('/api/availability/slots?'.http_build_query([
            'therapist_uid' => $therapist->uid, 'date' => $date->toDateString(),
        ]))->assertOk()->assertJsonPath('duration_minutes', 30)->assertJsonCount(4, 'slots');

        $therapist->is_active = false;
        $therapist->save();
        $this->getJson('/api/availability/slots?'.http_build_query([
            'therapist_uid' => $therapist->uid, 'date' => $date->toDateString(),
        ]))->assertNotFound();
    }
}
