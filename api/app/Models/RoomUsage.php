<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['appointment_id', 'room_id', 'started_at', 'ended_at', 'status'])]
class RoomUsage extends Model
{
    protected static function booted(): void
    {
        static::creating(function (RoomUsage $usage): void {
            $usage->uid ??= bin2hex(random_bytes(16));
        });
    }

    public function appointment(): BelongsTo { return $this->belongsTo(Appointment::class); }
    public function room(): BelongsTo { return $this->belongsTo(Room::class); }

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'ended_at' => 'datetime'];
    }
}
