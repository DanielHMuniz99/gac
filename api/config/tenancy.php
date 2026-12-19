<?php

return [
    'enabled' => env('TENANCY_ENABLED', true),
    'root_domain' => env('TENANT_ROOT_DOMAIN', 'localhost'),
    'first_slug' => env('TENANT_FIRST_SLUG', 'gacc'),
    'first_name' => env('TENANT_FIRST_NAME', 'GACC'),
    'local_master_password' => env('TENANT_LOCAL_MASTER_PASSWORD'),
    'invitation_url' => env('TENANT_INVITATION_URL', 'http://{tenant}.{root_domain}/primeiro-acesso#token={token}'),
    'registry_connection' => 'tenant_registry',
    'provisioner_connection' => 'tenant_provisioner',
    'runtime_connection' => 'tenant_runtime',
];
