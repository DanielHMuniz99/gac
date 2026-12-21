<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['therapist_id', 'starts_at', 'ends_at', 'reason'])]
class TherapistAvailabilityBlock extends Model
{
    protected static function booted(): void
    {
        static::creating(function (TherapistAvailabilityBlock $block): void {
            $block->uid ??= bin2hex(random_bytes(16));
        });
    }
}
