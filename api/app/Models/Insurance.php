<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'description'])]
class Insurance extends Model
{
    protected static function booted(): void
    {
        static::creating(function (Insurance $insurance): void {
            $insurance->uid ??= bin2hex(random_bytes(16));
        });
    }
}
