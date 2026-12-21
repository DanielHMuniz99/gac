<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['therapist_id', 'insurance_id', 'is_active', 'free_return', 'return_days'])]
class TherapistInsurance extends Model
{
    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'free_return' => 'boolean', 'return_days' => 'integer'];
    }

    public function insurance(): BelongsTo
    {
        return $this->belongsTo(Insurance::class);
    }

    protected static function booted(): void
    {
        static::creating(function (TherapistInsurance $therapistInsurance): void {
            $therapistInsurance->uid ??= bin2hex(random_bytes(16));
        });
    }
}
