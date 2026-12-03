<?php

use function PHPUnit\Framework\callback;

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'google' => [
        'client_id'         => env('GOOGLE_CLIENT_ID'),
        'client_secret'     => env('GOOGLE_CLIENT_SECRET'),
        'ios_client_id'     => env('GOOGLE_IOS_CLIENT_ID'),
        'redirect'          => env('GOOGLE_REDIRECT_URI'),
        'redirect_uri'      => env('GOOGLE_CALENDAR_REDIRECT_URI'),
    ],
    
    'callback' =>[
        'url' => env('CALLBACK'),
    ],

    'firebase' => [
        'credentials' => env('FIREBASE_CREDENTIALS'),
        'android_channel_id' => env('FCM_ANDROID_CHANNEL_ID'),
    ]
];
