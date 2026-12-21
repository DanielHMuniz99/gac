<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'is_active', 'is_shared', 'type', 'capacity', 'color', 'operational_status', 'resources', 'notes'])]
class Room extends Model
{
    protected static function booted(): void
    {
        static::creating(function (Room $room): void {
            $room->uid ??= bin2hex(random_bytes(16));
        });
        static::saving(function (Room $room): void {
            if ($room->isDirty('operational_status')) {
                $room->is_active = $room->operational_status === 'active';
            } elseif ($room->isDirty('is_active')) {
                $room->operational_status = $room->is_active ? 'active' : 'inactive';
            }
        });
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_shared' => 'boolean', 'capacity' => 'integer'];
    }
}
