<?php

namespace App\Services;

use App\Models\Tenant;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;

class TenantDatabaseManager
{
    public function connect(Tenant $tenant): void
    {
        $connection = config('tenancy.runtime_connection');
        $mysql = config('database.connections.mysql');

        Config::set("database.connections.{$connection}", array_replace($mysql, [
            'url' => null,
            'database' => $tenant->database_name,
            'username' => $tenant->database_username,
            'password' => $tenant->database_password,
        ]));

        DB::purge($connection);
        DB::setDefaultConnection($connection);
    }
}
