<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TenantBusinessHour extends Model
{
    protected $connection = 'tenant_registry';

    protected $fillable = ['tenant_id', 'day_of_week', 'starts_at', 'ends_at'];
}
