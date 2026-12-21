<?php

return [
    'default' => env('CACHE_STORE', env('DB_CONNECTION', 'sqlite') === 'sqlite' ? 'file' : 'database'),
    'stores' => [
        'array' => ['driver' => 'array', 'serialize' => false],
        'database' => ['driver' => 'database', 'connection' => null, 'table' => 'cache', 'lock_connection' => null, 'lock_table' => 'cache_locks'],
        'file' => ['driver' => 'file', 'path' => storage_path('framework/cache/data'), 'lock_path' => storage_path('framework/cache/data'), 'permission' => 0600],
    ],
    'prefix' => 'pp-cache-',
    'serializable_classes' => false,
];
