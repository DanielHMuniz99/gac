<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['patient_id', 'therapist_id', 'service_id', 'insurance_id', 'created_by', 'frequency', 'interval', 'weekdays', 'ends_type', 'ends_date', 'occurrence_count', 'starts_at', 'duration_minutes', 'status'])]
class AppointmentSeries extends Model
{
    protected static function booted(): void
    {
        static::creating(function (AppointmentSeries $series): void {
            $series->uid ??= bin2hex(random_bytes(16));
        });
    }

    public function patient(): BelongsTo { return $this->belongsTo(Patient::class); }
    public function therapist(): BelongsTo { return $this->belongsTo(User::class, 'therapist_id'); }
    public function service(): BelongsTo { return $this->belongsTo(Service::class); }
    public function insurance(): BelongsTo { return $this->belongsTo(Insurance::class); }
    public function appointments(): HasMany { return $this->hasMany(Appointment::class, 'series_id'); }

    protected function casts(): array
    {
        return ['weekdays' => 'array', 'ends_date' => 'date'];
    }
}
