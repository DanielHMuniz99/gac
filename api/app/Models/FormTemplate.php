<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class FormTemplate extends Model
{
    protected $guarded = [];

    protected static function booted(): void
    {
        static::creating(function (FormTemplate $template): void {
            $template->uid ??= bin2hex(random_bytes(16));
        });
    }

    protected function casts(): array
    {
        return [
            'schema' => 'array',
            'is_active' => 'boolean',
            'version' => 'integer',
        ];
    }

    /** Modelos padrão (sem dono) e os modelos criados pelo próprio usuário. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->where('is_active', true)->where(function (Builder $query) use ($user): void {
            $query->where(function (Builder $query): void {
                $query->whereNull('owner_id')->where('key', 'like', 'anamneses/%');
            })->orWhere('owner_id', $user->id);
        });
    }
}
