<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'duration_minutes', 'price'])]
class Service extends Model
{
    protected static function booted(): void
    {
        static::creating(function (Service $service): void {
            $service->uid ??= bin2hex(random_bytes(16));
        });
    }

    protected function casts(): array
    {
        return [
            'duration_minutes' => 'integer',
            'price' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }
}
