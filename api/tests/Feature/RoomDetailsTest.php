<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureTenantHost;
use App\Models\Appointment;
use App\Models\Patient;
use App\Models\Room;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\TenantScheduleSetting;
use App\Models\TherapistAvailability;
use App\Models\TherapistRoomAssignment;
use App\Models\TherapistRoomMode;
use App\Models\TherapistService;
use App\Models\User;
use App\Services\AppointmentRoomReservationService;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RoomDetailsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', [
            '--database' => 'tenant_registry',
            '--path' => 'database/migrations/tenant_registry',
        ])->assertExitCode(0);
        $tenant = Tenant::create([
            'name' => 'Clínica A', 'slug' => 'clinica-a', 'database_name' => 'tenant_a',
            'database_username' => 'tenant_a', 'database_password' => 'unused', 'is_active' => true,
        ]);
        $this->app->instance(EnsureTenantHost::class, new class($tenant)
        {
            public function __construct(private Tenant $tenant) {}

            public function handle(Request $request, Closure $next)
            {
                $request->attributes->set('tenant', $this->tenant);
                return $next($request);
            }
        });
        $this->actingAs(User::factory()->create(['role' => 'master', 'is_active' => true, 'must_change_password' => false]));
    }

    public function test_room_details_are_persisted_and_maintenance_rooms_are_not_available(): void
    {
        $payload = [
            'name' => 'Sala A', 'type' => 'Consultório', 'capacity' => 3, 'color' => '#aabbcc',
            'is_shared' => true, 'operational_status' => 'maintenance',
            'resources' => "Maca\nCadeiras", 'notes' => 'Em reforma',
        ];
        $response = $this->postJson('/api/settings/rooms', $payload)->assertCreated()
            ->assertJsonPath('room.operational_status', 'maintenance')
            ->assertJsonPath('room.is_active', false)
            ->assertJsonPath('room.is_shared', true)
            ->assertJsonPath('room.capacity', 3);
        $uid = $response->json('room.uid');
        $this->assertDatabaseHas('rooms', [...$payload, 'uid' => $uid, 'is_active' => false]);
        $this->getJson('/api/settings/rooms')->assertOk()
            ->assertJsonPath('rooms.0.type', 'Consultório')
            ->assertJsonPath('rooms.0.color', '#aabbcc')
            ->assertJsonPath('rooms.0.resources', "Maca\nCadeiras")
            ->assertJsonPath('rooms.0.notes', 'Em reforma')
            ->assertJsonPath('rooms.0.operational_status', 'maintenance');

        $therapist = User::factory()->create(['role' => 'therapist', 'is_active' => true]);
        $appointment = new Appointment([
            'therapist_id' => $therapist->id, 'appointment_type' => 'consultation',
            'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHour(),
        ]);
        $appointment->setRelation('therapist', $therapist);
        $this->assertSame([], app(AppointmentRoomReservationService::class)->options($appointment)['rooms']);

        $this->patchJson("/api/settings/rooms/{$uid}", ['is_active' => true])->assertOk()
            ->assertJsonPath('room.operational_status', 'active')->assertJsonPath('room.is_active', true);
        $this->assertCount(1, app(AppointmentRoomReservationService::class)->options($appointment)['rooms']);
        $this->patchJson("/api/settings/rooms/{$uid}", ['is_active' => false])->assertOk()
            ->assertJsonPath('room.operational_status', 'inactive')->assertJsonPath('room.is_active', false);
    }

    public function test_old_payload_defaults_and_invalid_details(): void
    {
        $this->postJson('/api/settings/rooms', ['name' => 'Sala simples'])->assertCreated()
            ->assertJsonPath('room.operational_status', 'active')->assertJsonPath('room.is_active', true)
            ->assertJsonPath('room.is_shared', false);
        $this->postJson('/api/settings/rooms', [
            'name' => 'Sala inválida', 'capacity' => 0, 'color' => 'red', 'operational_status' => 'broken',
        ])->assertUnprocessable()->assertJsonValidationErrors(['capacity', 'color', 'operational_status']);
        $this->assertDatabaseCount('rooms', 1);
    }

    public function test_migration_preserves_existing_room_statuses(): void
    {
        $migration = require database_path('migrations/2026_12_21_000030_add_room_details.php');
        $migration->down();
        DB::table('rooms')->insert([
            ['uid' => str_repeat('a', 32), 'name' => 'Ativa', 'is_active' => true, 'is_shared' => false],
            ['uid' => str_repeat('b', 32), 'name' => 'Inativa', 'is_active' => false, 'is_shared' => false],
        ]);
        $migration->up();
        $this->assertSame('active', Room::where('name', 'Ativa')->firstOrFail()->operational_status);
        $this->assertSame('inactive', Room::where('name', 'Inativa')->firstOrFail()->operational_status);
    }

    public function test_booking_with_default_mode_does_not_reserve_room_in_advance(): void
    {
        [$payload] = $this->bookingFixture();

        $this->postJson('/api/appointments', $payload)->assertCreated()
            ->assertJsonPath('appointment.status', 'pending')
            ->assertJsonPath('appointment.room', null);
        TenantScheduleSetting::create(['tenant_id' => Tenant::firstOrFail()->id, 'room_reservation_mode' => 'at_start']);
        $payload['starts_at'] = '10:00';
        $this->postJson('/api/appointments', $payload)->assertCreated()->assertJsonPath('appointment.room', null);
        $this->assertDatabaseCount('appointments', 2);
        $this->assertDatabaseCount('appointment_room_reservations', 0);
    }

    public function test_advance_reservation_respects_fixed_and_dynamic_room_modes_for_bookings_and_series(): void
    {
        [$payload, $therapist, $room] = $this->bookingFixture();
        TenantScheduleSetting::create(['tenant_id' => Tenant::firstOrFail()->id, 'room_reservation_mode' => 'advance']);

        $this->postJson('/api/appointments', $payload)->assertCreated()
            ->assertJsonPath('appointment.room.uid', $room->uid)
            ->assertJsonPath('appointment.room_reservation_status', 'reserved');

        TherapistRoomMode::create(['therapist_id' => $therapist->id, 'mode' => 'dynamic']);
        $payload['starts_at'] = '10:00';
        $this->postJson('/api/appointments', $payload)->assertCreated()
            ->assertJsonPath('appointment.room', null);

        TherapistRoomMode::where('therapist_id', $therapist->id)->update(['mode' => 'fixed']);
        $this->postJson('/api/appointment-series', [
            'patient_uid' => $payload['patient_uid'], 'therapist_uid' => $payload['therapist_uid'],
            'service_uid' => $payload['service_uid'], 'starts_on' => $payload['date'],
            'starts_at' => '11:00', 'frequency' => 'once', 'interval' => 1,
        ])->assertCreated();
        $this->assertDatabaseCount('appointments', 3);
        $this->assertDatabaseCount('appointment_room_reservations', 2);
    }

    private function bookingFixture(): array
    {
        $this->travelTo(now()->setDate(2030, 1, 7)->setTime(8, 0));
        $date = now()->addDay()->startOfDay();
        $therapist = User::factory()->create(['role' => 'therapist', 'is_active' => true]);
        $patient = Patient::create(['name' => 'Paciente A', 'birth_date' => '1990-01-01']);
        $service = Service::create(['name' => 'Sessão', 'duration_minutes' => 60]);
        $room = Room::create(['name' => 'Sala A', 'is_active' => true, 'is_shared' => false]);
        TherapistService::create(['therapist_id' => $therapist->id, 'service_id' => $service->id, 'is_active' => true]);
        TherapistAvailability::create(['therapist_id' => $therapist->id, 'day_of_week' => $date->dayOfWeek, 'starts_at' => '09:00:00', 'ends_at' => '12:00:00']);
        TherapistRoomAssignment::create(['therapist_id' => $therapist->id, 'room_id' => $room->id, 'day_of_week' => $date->dayOfWeek, 'starts_at' => '09:00:00', 'ends_at' => '12:00:00', 'is_active' => true]);

        return [[
            'patient_uid' => $patient->uid, 'therapist_uid' => $therapist->uid,
            'service_uid' => $service->uid, 'date' => $date->toDateString(), 'starts_at' => '09:00',
        ], $therapist, $room];
    }
}
