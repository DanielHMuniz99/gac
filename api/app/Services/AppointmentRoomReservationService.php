<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\AppointmentRoomReservation;
use App\Models\Room;
use App\Models\TenantScheduleSetting;
use App\Models\TherapistRoomAssignment;
use Carbon\CarbonImmutable;

class AppointmentRoomReservationService
{
    public function reserve(Appointment $appointment, ?int $tenantId, bool $atStart = false): ?AppointmentRoomReservation
    {
        if (! $tenantId || ! $appointment->therapist_id || $appointment->appointment_type === 'event') return null;
        $existing = AppointmentRoomReservation::query()->where('appointment_id', $appointment->id)->first();
        if ($existing) {
            if ($atStart && $existing->status === 'reserved') {
                $existing->status = 'in_use';
                $existing->save();
            }
            return $existing;
        }

        $setting = TenantScheduleSetting::query()->find($tenantId);
        $mode = $setting?->room_reservation_mode ?? 'at_start';
        if (! $atStart && $mode !== 'advance') return null;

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
            $conflict = AppointmentRoomReservation::query()->where('room_id', $room->id)
                ->whereIn('status', ['reserved', 'in_use'])
                ->where('starts_at', '<', $end->toDateTimeString())->where('ends_at', '>', $start->toDateTimeString())
                ->exists();
            if ($conflict) continue;

            return AppointmentRoomReservation::query()->create([
                'appointment_id' => $appointment->id,
                'room_id' => $room->id,
                'starts_at' => $start->toDateTimeString(),
                'ends_at' => $end->toDateTimeString(),
                'status' => $atStart ? 'in_use' : 'reserved',
            ]);
        }

        return null;
    }

    public function finish(Appointment $appointment, string $appointmentStatus): void
    {
        $reservation = AppointmentRoomReservation::query()->where('appointment_id', $appointment->id)
            ->whereIn('status', ['reserved', 'in_use'])->first();
        if (! $reservation) return;
        $reservation->status = $appointmentStatus === 'completed' ? 'completed' : 'cancelled';
        $reservation->save();
    }
}
