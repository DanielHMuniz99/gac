<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CareCycle extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['planned_intake_ends_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (CareCycle $cycle): void {
            $cycle->uid ??= bin2hex(random_bytes(16));
        });
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }
}
