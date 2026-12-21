<?php

return [
    'password' => ['min' => 10, 'max' => 200],
    'session_absolute_hours' => (int) env('SESSION_MAX_HOURS', 12),
    'max_sessions' => 10,
    'trusted_proxies' => array_values(array_filter(array_map('trim', explode(',', (string) env('TRUSTED_PROXIES', ''))))),
    'seed' => ['sample' => false],
];
