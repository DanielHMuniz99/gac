<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'birth_date', 'guardian_name', 'phone', 'email'])]
class Patient extends Model
{
    protected static function booted(): void
    {
        static::creating(function (Patient $patient): void {
            $patient->uid ??= bin2hex(random_bytes(16));
        });
    }

    protected function casts(): array
    {
        return [
            'birth_date' => 'date:Y-m-d',
            'is_active' => 'boolean',
        ];
    }
}
