<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TenantAppearance extends Model
{
    protected $connection = 'tenant_registry';

    protected $primaryKey = 'tenant_id';

    public $incrementing = false;

    protected $fillable = [
        'tenant_id',
        'browser_title',
        'primary_color',
        'login_message',
        'logo_data',
        'logo_mime',
    ];
}
