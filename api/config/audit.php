<?php

return [
    'enabled' => env('AUDIT_ENABLED', false),
    'mongodb_uri' => env('AUDIT_MONGODB_URI', 'mongodb://mongodb:27017'),
    'database' => env('AUDIT_MONGODB_DATABASE', 'platform_audit'),
];
