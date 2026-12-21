<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\AppointmentRoomReservation;
use App\Models\Room;
use App\Models\RoomBlock;
use App\Models\RoomUsage;
use App\Models\TenantScheduleSetting;
use App\Models\TherapistRoomMode;
use App\Models\TherapistRoomAssignment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

class AppointmentRoomReservationService
{
    public function reserve(Appointment $appointment, ?int $tenantId): ?AppointmentRoomReservation
    {
        if (! $tenantId || ! $appointment->therapist_id || $appointment->appointment_type === 'event') return null;
        $existing = AppointmentRoomReservation::query()->where('appointment_id', $appointment->id)->first();
        if ($existing) return $existing;

        $setting = TenantScheduleSetting::query()->find($tenantId);
        $mode = $setting?->room_reservation_mode ?? 'at_start';
        if ($mode !== 'advance') return null;
        if ($this->professionalMode($appointment->therapist) !== 'fixed') return null;

        $start = CarbonImmutable::parse($appointment->starts_at);
        $end = CarbonImmutable::parse($appointment->ends_at);
        if ($start->toDateString() !== $end->toDateString()) return null;
        $assignments = TherapistRoomAssignment::query()->where('therapist_id', $appointment->therapist_id)
            ->where('day_of_week', $start->dayOfWeek)->where('is_active', true)
            ->where('starts_at', '<=', $start->format('H:i:s'))->where('ends_at', '>=', $end->format('H:i:s'))
            ->orderBy('starts_at')->get(['id', 'room_id']);

        foreach ($assignments as $assignment) {
            $room = Room::query()->whereKey($assignment->room_id)->where('is_active', true)->lockForUpdate()->first();
            if (! $room) continue;
            if ($this->hasBlock($room, $start, $end) || (! $room->is_shared && $this->hasReservationConflict($room, $start, $end, $appointment->id))) continue;

            return AppointmentRoomReservation::query()->create([
                'appointment_id' => $appointment->id,
                'room_id' => $room->id,
                'starts_at' => $start->toDateTimeString(),
                'ends_at' => $end->toDateTimeString(),
                'status' => 'reserved',
            ]);
        }

        return null;
    }

    public function professionalMode(User $therapist): string
    {
        $explicit = TherapistRoomMode::query()->where('therapist_id', $therapist->id)->value('mode');
        if (in_array($explicit, ['fixed', 'dynamic'], true)) return $explicit;

        return TherapistRoomAssignment::query()->where('therapist_id', $therapist->id)->where('is_active', true)->exists()
            ? 'fixed'
            : 'dynamic';
    }

    /** @return array{mode: string, reservation: array|null, rooms: array, without_room_allowed: bool} */
    public function options(Appointment $appointment, bool $includeReallocationOptions = false): array
    {
        if (! $appointment->therapist_id || $appointment->appointment_type === 'event') {
            return ['mode' => 'dynamic', 'reservation' => null, 'rooms' => [], 'without_room_allowed' => true];
        }
        $mode = $appointment->therapist ? $this->professionalMode($appointment->therapist) : 'dynamic';
        $existing = AppointmentRoomReservation::query()->with('room')->where('appointment_id', $appointment->id)
            ->whereIn('status', ['reserved', 'in_use'])->first();
        $start = CarbonImmutable::parse($appointment->starts_at);
        $end = $start->addMinutes(60);
        $reservedRoom = null;
        if ($existing) {
            $room = $existing->room;
            if ($room && $room->is_active && ! $this->hasBlock($room, $start, $end)
                && ($room->is_shared || ! $this->hasReservationConflict($room, $start, $end, $appointment->id))) {
                $reservedRoom = $room;
                if (! $includeReallocationOptions) {
                    return ['mode' => $mode, 'reservation' => $room->only('uid', 'name'), 'rooms' => [$this->presentRoom($room, true, 'Reserva vinculada ao agendamento')], 'without_room_allowed' => true];
                }
            }
        }

        $query = Room::query()->where('is_active', true)->orderBy('name');
        if ($mode === 'fixed' && ! $includeReallocationOptions) {
            $assignmentRoomIds = TherapistRoomAssignment::query()->where('therapist_id', $appointment->therapist_id)
                ->where('day_of_week', $start->dayOfWeek)->where('is_active', true)
                ->where('starts_at', '<=', $start->format('H:i:s'))->where('ends_at', '>=', $end->format('H:i:s'))
                ->pluck('room_id');
            $query->whereIn('id', $assignmentRoomIds);
        }
        $rooms = $query->get();
        return [
            'mode' => $mode,
            'reservation' => $reservedRoom?->only('uid', 'name'),
            'rooms' => $rooms->map(fn (Room $room) => $this->presentRoom(
                $room,
                ! $this->hasBlock($room, $start, $end) && ($room->is_shared || ! $this->hasReservationConflict($room, $start, $end, $appointment->id)),
                $this->hasBlock($room, $start, $end) ? 'Bloqueio administrativo' : ((! $room->is_shared && $this->hasReservationConflict($room, $start, $end, $appointment->id)) ? 'Sala ocupada' : null),
            ))->values()->all(),
            'without_room_allowed' => true,
        ];
    }

    public function reassign(Appointment $appointment, string $roomUid): AppointmentRoomReservation
    {
        if (! $appointment->therapist_id || $appointment->appointment_type === 'event') {
            throw ValidationException::withMessages(['room_uid' => 'Este agendamento não pode receber uma sala.']);
        }

        $room = Room::query()->where('uid', $roomUid)->where('is_active', true)->lockForUpdate()->first();
        if (! $room) throw ValidationException::withMessages(['room_uid' => 'Sala não encontrada ou inativa.']);
        $start = CarbonImmutable::parse($appointment->starts_at);
        $end = CarbonImmutable::parse($appointment->ends_at);
        if ($this->hasBlock($room, $start, $end)) {
            throw ValidationException::withMessages(['room_uid' => 'A sala possui um bloqueio administrativo nesse período.']);
        }
        if (! $room->is_shared && $this->hasReservationConflict($room, $start, $end, $appointment->id)) {
            throw ValidationException::withMessages(['room_uid' => 'A sala já está reservada nesse período.']);
        }

        $reservation = AppointmentRoomReservation::query()->firstOrNew(['appointment_id' => $appointment->id]);
        $reservation->room_id = $room->id;
        $reservation->starts_at = $start;
        $reservation->ends_at = $end;
        $reservation->actual_started_at = null;
        $reservation->actual_ended_at = null;
        $reservation->status = 'reserved';
        $reservation->save();

        return $reservation;
    }

    public function start(Appointment $appointment, ?int $tenantId, ?string $roomUid): ?AppointmentRoomReservation
    {
        if (! $tenantId || ! $appointment->therapist_id || $appointment->appointment_type === 'event') return null;
        $existing = AppointmentRoomReservation::query()->where('appointment_id', $appointment->id)
            ->whereIn('status', ['reserved', 'in_use'])->first();
        $start = CarbonImmutable::now();
        $duration = max(1, CarbonImmutable::parse($appointment->starts_at)->diffInMinutes(CarbonImmutable::parse($appointment->ends_at)));
        $end = $start->addMinutes($duration);
        if ($existing) {
            $room = Room::query()->whereKey($existing->room_id)->where('is_active', true)->lockForUpdate()->first();
            if ($room && ! $this->hasBlock($room, $start, $end)
                && ($room->is_shared || ! $this->hasReservationConflict($room, $start, $end, $appointment->id))) {
                $existing->status = 'in_use';
                $existing->actual_started_at ??= $start;
                $existing->starts_at = $start;
                $existing->ends_at = $end;
                $existing->save();
                $this->recordUsage($appointment, $room, $start);
                return $existing;
            }
            if (! $roomUid) {
                $wasInUse = $existing->status === 'in_use';
                $existing->status = 'cancelled';
                if ($wasInUse) $existing->actual_ended_at = $start;
                $existing->save();
                return null;
            }
        }
        if (! $roomUid) return null;

        $room = Room::query()->where('uid', $roomUid)->where('is_active', true)->lockForUpdate()->first();
        if (! $room) throw ValidationException::withMessages(['room_uid' => 'Sala não encontrada ou inativa.']);
        $mode = $this->professionalMode($appointment->therapist);
        if ($mode === 'fixed') {
            $scheduledStart = CarbonImmutable::parse($appointment->starts_at);
            $scheduledEnd = CarbonImmutable::parse($appointment->ends_at);
            $matchesAssignment = TherapistRoomAssignment::query()->where('therapist_id', $appointment->therapist_id)
                ->where('room_id', $room->id)->where('day_of_week', $scheduledStart->dayOfWeek)->where('is_active', true)
                ->where('starts_at', '<=', $scheduledStart->format('H:i:s'))
                ->where('ends_at', '>=', $scheduledEnd->format('H:i:s'))->exists();
            if (! $matchesAssignment) throw ValidationException::withMessages(['room_uid' => 'A sala não corresponde à alocação fixa do profissional.']);
        }
        if ($this->hasBlock($room, $start, $end)) {
            throw ValidationException::withMessages(['room_uid' => 'A sala possui um bloqueio administrativo nesse período.']);
        }
        if (! $room->is_shared && $this->hasReservationConflict($room, $start, $end, $appointment->id)) {
            throw ValidationException::withMessages(['room_uid' => 'A sala foi ocupada por outro atendimento. Escolha outra sala.']);
        }

        $reservation = $existing ?? new AppointmentRoomReservation(['appointment_id' => $appointment->id]);
        $reservation->room_id = $room->id;
        $reservation->starts_at = $start;
        $reservation->ends_at = $end;
        $reservation->actual_started_at ??= $start;
        $reservation->actual_ended_at = null;
        $reservation->status = 'in_use';
        $reservation->save();
        $this->recordUsage($appointment, $room, $start);
        return $reservation;
    }

    public function finish(Appointment $appointment, string $appointmentStatus): void
    {
        $reservation = AppointmentRoomReservation::query()->where('appointment_id', $appointment->id)
            ->whereIn('status', ['reserved', 'in_use'])->first();
        if ($reservation) {
            $wasInUse = $reservation->status === 'in_use';
            $reservation->status = $appointmentStatus === 'completed' ? 'completed' : 'cancelled';
            if ($wasInUse) $reservation->actual_ended_at = now();
            $reservation->save();
        }
        $usage = RoomUsage::query()->where('appointment_id', $appointment->id)->where('status', 'in_use')->first();
        if ($usage) {
            $usage->status = $appointmentStatus === 'completed' ? 'completed' : 'cancelled';
            $usage->ended_at = now();
            $usage->save();
        }
    }

    private function hasBlock(Room $room, CarbonImmutable $start, CarbonImmutable $end): bool
    {
        return RoomBlock::query()->where('room_id', $room->id)->where('is_active', true)
            ->where('starts_at', '<', $end->toDateTimeString())->where('ends_at', '>', $start->toDateTimeString())->exists();
    }

    private function hasReservationConflict(Room $room, CarbonImmutable $start, CarbonImmutable $end, int $appointmentId): bool
    {
        $hasReservation = AppointmentRoomReservation::query()->where('room_id', $room->id)->where('appointment_id', '!=', $appointmentId)
            ->whereIn('status', ['reserved', 'in_use'])
            ->where('starts_at', '<', $end->toDateTimeString())->where('ends_at', '>', $start->toDateTimeString())->exists();
        if ($hasReservation) return true;

        return RoomUsage::query()->where('room_id', $room->id)->where('appointment_id', '!=', $appointmentId)
            ->where('status', 'in_use')->where('started_at', '<', $end->toDateTimeString())
            ->where(fn ($query) => $query->whereNull('ended_at')->orWhere('ended_at', '>', $start->toDateTimeString()))->exists();
    }

    private function recordUsage(Appointment $appointment, Room $room, CarbonImmutable $startedAt): RoomUsage
    {
        $usage = RoomUsage::query()->firstOrNew(['appointment_id' => $appointment->id]);
        $usage->room_id = $room->id;
        $usage->started_at = $startedAt;
        $usage->ended_at = null;
        $usage->status = 'in_use';
        $usage->save();
        return $usage;
    }

    private function presentRoom(Room $room, bool $canSelect, ?string $reason): array
    {
        return ['uid' => $room->uid, 'name' => $room->name, 'is_shared' => $room->is_shared, 'can_select' => $canSelect, 'reason' => $reason];
    }
}
