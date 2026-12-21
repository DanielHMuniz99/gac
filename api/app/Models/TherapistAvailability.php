<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['therapist_id', 'day_of_week', 'starts_at', 'ends_at'])]
class TherapistAvailability extends Model
{
    protected static function booted(): void
    {
        static::creating(function (TherapistAvailability $availability): void {
            $availability->uid ??= bin2hex(random_bytes(16));
        });
    }
}
