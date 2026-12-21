<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['therapist_id', 'mode'])]
class TherapistRoomMode extends Model
{
    public function therapist(): BelongsTo { return $this->belongsTo(User::class, 'therapist_id'); }
}
