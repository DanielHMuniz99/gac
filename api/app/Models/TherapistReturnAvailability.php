<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['therapist_insurance_id', 'day_of_week', 'specific_date', 'starts_at', 'ends_at', 'is_active'])]
class TherapistReturnAvailability extends Model
{
    protected static function booted(): void
    {
        static::creating(function (TherapistReturnAvailability $availability): void {
            $availability->uid ??= bin2hex(random_bytes(16));
        });
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
