<?php

$extraOrigins = array_values(array_filter(array_map(
    'trim',
    explode(',', (string) env('CORS_ALLOWED_ORIGINS', ''))
)));

$defaultOrigins = [
    'https://classgoapp.com',
    'https://www.classgoapp.com',
    'http://localhost',
    'http://localhost:8080',
    'http://localhost:5173',
    'http://127.0.0.1',
    'http://127.0.0.1:8080',
    'http://127.0.0.1:5173',
    'http://10.0.2.2:8080',
];

$localPatterns = env('APP_ENV', 'production') === 'local'
    ? [
        '#^https?://localhost(:\d+)?$#',
        '#^https?://127\.0\.0\.1(:\d+)?$#',
        '#^https?://10\.0\.2\.2(:\d+)?$#',
        '#^https?://192\.168\.\d+\.\d+(:\d+)?$#',
        '#^https?://10\.\d+\.\d+\.\d+(:\d+)?$#',
        '#^https?://172\.(1[6-9]|2\d|3[0-1])\.\d+\.\d+(:\d+)?$#',
    ]
    : [];

return [

    'paths' => [
        'api/*',
        'sanctum/csrf-cookie',
        'broadcasting/auth',
        'solicitud-clase/*',
        'student/*',
        'tutor/*',
    ],

    'allowed_methods' => ['*'],

    'allowed_origins' => array_values(array_unique(array_merge($defaultOrigins, $extraOrigins))),

    'allowed_origins_patterns' => $localPatterns,

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => true,

];
