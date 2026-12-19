<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Tenant extends Model
{
    protected $connection = 'tenant_registry';

    protected $fillable = [
        'name',
        'slug',
        'database_name',
        'database_username',
        'database_password',
        'is_active',
        'status',
        'provisioning_master_name',
        'provisioning_master_email',
        'provisioning_error',
        'invitation_dispatched',
    ];

    protected $hidden = [
        'database_username',
        'database_password',
        'provisioning_master_email',
        'provisioning_master_name',
    ];

    protected function casts(): array
    {
        return [
            'database_password' => 'encrypted',
            'is_active' => 'boolean',
            'invitation_dispatched' => 'boolean',
        ];
    }
}
