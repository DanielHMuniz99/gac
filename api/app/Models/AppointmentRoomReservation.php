<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['appointment_id', 'room_id', 'starts_at', 'ends_at', 'actual_started_at', 'actual_ended_at', 'status'])]
class AppointmentRoomReservation extends Model
{
    protected static function booted(): void
    {
        static::creating(function (AppointmentRoomReservation $reservation): void {
            $reservation->uid ??= bin2hex(random_bytes(16));
        });
    }

    public function room(): BelongsTo { return $this->belongsTo(Room::class); }
    public function appointment(): BelongsTo { return $this->belongsTo(Appointment::class); }

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'actual_started_at' => 'datetime', 'actual_ended_at' => 'datetime'];
    }
}
