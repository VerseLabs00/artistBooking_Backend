<?php

return [



    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'cloudinary' => [
        'url' => env('CLOUDINARY_URL'),
    ],

    'payhere' => [
        'merchant_id'     => env('PAYHERE_MERCHANT_ID'),
        'merchant_secret' => env('PAYHERE_MERCHANT_SECRET'),
        'sandbox'         => env('PAYHERE_SANDBOX', true),
        // Checkout return pages. Production uses the live site; local uses Vite.
        // Existing PAYHERE_* keys on the server still override these if present.
        'return_url' => env(
            'PAYHERE_RETURN_URL',
            (env('APP_ENV') === 'production' ? 'https://performa.lk' : 'http://localhost:5173') . '/booking/success'
        ),
        'cancel_url' => env(
            'PAYHERE_CANCEL_URL',
            (env('APP_ENV') === 'production' ? 'https://performa.lk' : 'http://localhost:5173') . '/booking/cancel'
        ),
        'artist_return_url' => env(
            'ARTIST_PAYMENT_RETURN_URL',
            (env('APP_ENV') === 'production' ? 'https://performa.lk' : 'http://localhost:5173') . '/payment/success'
        ),
        'artist_cancel_url' => env(
            'ARTIST_PAYMENT_CANCEL_URL',
            (env('APP_ENV') === 'production' ? 'https://performa.lk' : 'http://localhost:5173') . '/payment/cancel'
        ),
    ],

    'google' => [
        'client_id'     => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect'      => env('GOOGLE_REDIRECT_URI', 'http://localhost:8000/api/auth/google/callback'),
    ],

    'facebook' => [
        'client_id'     => env('FACEBOOK_CLIENT_ID'),
        'client_secret' => env('FACEBOOK_CLIENT_SECRET'),
        'redirect'      => env('FACEBOOK_REDIRECT_URI', 'http://localhost:8000/api/auth/facebook/callback'),
    ],

];
