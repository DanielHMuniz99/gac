<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['therapist_id', 'room_id', 'day_of_week', 'starts_at', 'ends_at', 'is_active'])]
class TherapistRoomAssignment extends Model
{
    protected static function booted(): void
    {
        static::creating(function (TherapistRoomAssignment $assignment): void {
            $assignment->uid ??= bin2hex(random_bytes(16));
        });
    }

    public function therapist(): BelongsTo { return $this->belongsTo(User::class, 'therapist_id'); }
    public function room(): BelongsTo { return $this->belongsTo(Room::class); }

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
