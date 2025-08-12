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

    /*
    |--------------------------------------------------------------------------
    | Review Aggregation Services
    |--------------------------------------------------------------------------
    |
    | Configuration for external services used to fetch app store reviews.
    |
    */

    'serpapi' => [
        'key' => env('SERPAPI_KEY'),
        'enabled' => env('SERPAPI_ENABLED', false),
    ],

    'app_store' => [
        'enabled' => env('APP_STORE_ENABLED', true),
        'default_country' => env('APP_STORE_DEFAULT_COUNTRY', 'us'),
    ],

    'play_store' => [
        'enabled' => env('PLAY_STORE_ENABLED', true),
        'use_mock_data' => env('PLAY_STORE_USE_MOCK_DATA', true),
    ],

];
