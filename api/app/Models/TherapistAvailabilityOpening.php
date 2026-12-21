<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['therapist_id', 'starts_on', 'ends_on', 'starts_at', 'ends_at', 'slot_minutes'])]
class TherapistAvailabilityOpening extends Model
{
    protected static function booted(): void
    {
        static::creating(function (TherapistAvailabilityOpening $opening): void {
            $opening->uid ??= bin2hex(random_bytes(16));
        });
    }
}
