<?php

$https = str_starts_with((string) env('APP_URL', ''), 'https://');

return [
    'driver' => env('SESSION_DRIVER', 'database'),
    'lifetime' => (int) env('SESSION_IDLE_MINUTES', 120),
    'expire_on_close' => false,
    'encrypt' => true,
    'files' => storage_path('framework/sessions'),
    'connection' => null,
    'table' => 'sessions',
    'store' => null,
    'lottery' => [2, 100],
    'cookie' => $https ? '__Host-sid' : 'sid',
    'path' => '/',
    'domain' => null,
    'secure' => $https,
    'http_only' => true,
    'same_site' => 'strict',
    'partitioned' => false,
    'serialization' => 'json',
];
