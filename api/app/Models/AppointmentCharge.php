<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['appointment_id', 'description', 'amount', 'status'])]
class AppointmentCharge extends Model
{
    protected static function booted(): void
    {
        static::creating(function (AppointmentCharge $charge): void {
            $charge->uid ??= bin2hex(random_bytes(16));
        });
    }

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }
}
