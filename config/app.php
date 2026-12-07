<?php

return [



    'name' => env('APP_NAME', 'Laravel'),



    'env' => env('APP_ENV', 'production'),



    'debug' => (bool) env('APP_DEBUG', false),



    'url' => env('APP_URL', 'http://localhost'),

    // Public website. Uses the existing APP_ENV already on the server.
    // No extra .env key is required. Local stays on the Vite dev server.
    'frontend_url' => env('FRONTEND_URL', env('APP_ENV') === 'production'
        ? 'https://performa.lk'
        : 'http://localhost:5173'),



    'timezone' => 'UTC',



    'locale' => env('APP_LOCALE', 'en'),

    'fallback_locale' => env('APP_FALLBACK_LOCALE', 'en'),

    'faker_locale' => env('APP_FAKER_LOCALE', 'en_US'),



    'cipher' => 'AES-256-CBC',

    'key' => env('APP_KEY'),

    'previous_keys' => [
        ...array_filter(
            explode(',', (string) env('APP_PREVIOUS_KEYS', ''))
        ),
    ],



    'maintenance' => [
        'driver' => env('APP_MAINTENANCE_DRIVER', 'file'),
        'store' => env('APP_MAINTENANCE_STORE', 'database'),
    ],

];
