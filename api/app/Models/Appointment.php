<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['patient_id', 'therapist_id', 'service_id', 'insurance_id', 'created_by', 'series_id', 'series_occurrence_date', 'starts_at', 'ends_at', 'status', 'appointment_type', 'event_title', 'visibility', 'notes'])]
class Appointment extends Model
{
    public const OCCUPYING_STATUSES = ['pending', 'confirmed', 'in_progress'];

    protected static function booted(): void
    {
        static::creating(function (Appointment $appointment): void {
            $appointment->uid ??= bin2hex(random_bytes(16));
        });
    }

    public function patient(): BelongsTo { return $this->belongsTo(Patient::class); }
    public function therapist(): BelongsTo { return $this->belongsTo(User::class, 'therapist_id'); }
    public function service(): BelongsTo { return $this->belongsTo(Service::class); }
    public function insurance(): BelongsTo { return $this->belongsTo(Insurance::class); }
    public function charge(): HasOne { return $this->hasOne(AppointmentCharge::class); }
    public function participants(): BelongsToMany { return $this->belongsToMany(User::class, 'appointment_participants', 'appointment_id', 'therapist_id'); }
    public function series(): BelongsTo { return $this->belongsTo(AppointmentSeries::class, 'series_id'); }
    public function roomReservation(): HasOne { return $this->hasOne(AppointmentRoomReservation::class); }
    public function roomUsage(): HasOne { return $this->hasOne(RoomUsage::class); }

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }
}
