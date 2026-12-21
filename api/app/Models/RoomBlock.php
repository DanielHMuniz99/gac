<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['room_id', 'starts_at', 'ends_at', 'reason', 'is_active'])]
class RoomBlock extends Model
{
    protected static function booted(): void
    {
        static::creating(function (RoomBlock $block): void {
            $block->uid ??= bin2hex(random_bytes(16));
        });
    }

    public function room(): BelongsTo { return $this->belongsTo(Room::class); }

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'is_active' => 'boolean'];
    }
}
