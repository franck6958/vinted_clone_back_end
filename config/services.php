<?php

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
        'key' => env('POSTMARK_API_KEY', null),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY', null),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN', null),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL', null),
        ],
    ],

    // ... autres services

    'chariow' => [
        'payment_url' => env('CHARIOW_PAYMENT_URL'),
        'api_key' => env('CHARIOW_API_KEY'),
        'secret_key' => env('CHARIOW_SECRET_KEY'),
        'webhook_secret' => env('CHARIOW_WEBHOOK_SECRET'),
        'currency' => env('CHARIOW_CURRENCY', 'XAF'),
        'success_url' => env('CHARIOW_SUCCESS_URL'),
        'cancel_url' => env('CHARIOW_CANCEL_URL'),
    ],

];
