<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['therapist_id', 'service_id', 'is_active'])]
class TherapistService extends Model
{
    protected static function booted(): void
    {
        static::creating(function (TherapistService $therapistService): void {
            $therapistService->uid ??= bin2hex(random_bytes(16));
        });
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
