<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['therapist_insurance_id', 'day_of_week', 'starts_at', 'ends_at'])]
class TherapistInsuranceAvailability extends Model
{
    protected static function booted(): void
    {
        static::creating(function (TherapistInsuranceAvailability $availability): void {
            $availability->uid ??= bin2hex(random_bytes(16));
        });
    }
}
