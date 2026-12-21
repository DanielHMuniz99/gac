<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['tenant_id', 'date', 'name', 'behavior'])]
class TenantCalendarHoliday extends Model
{
    protected $connection = 'tenant_registry';

    protected function casts(): array
    {
        return ['date' => 'date'];
    }
}
