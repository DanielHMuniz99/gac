<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'is_active'])]
class Room extends Model
{
    protected static function booted(): void
    {
        static::creating(function (Room $room): void {
            $room->uid ??= bin2hex(random_bytes(16));
        });
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
