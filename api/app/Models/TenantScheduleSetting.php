<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TenantScheduleSetting extends Model
{
    protected $connection = 'tenant_registry';

    protected $primaryKey = 'tenant_id';

    public $incrementing = false;

    protected $fillable = ['tenant_id', 'restrict_to_business_hours', 'holiday_mode', 'room_reservation_mode'];

    protected function casts(): array
    {
        return ['restrict_to_business_hours' => 'boolean'];
    }
}
