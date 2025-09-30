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

    'fraud_detection' => [
        'api_key' => env('VIRUSTOTAL_API_KEY'),
        'base_url' => env('FRAUD_DETECTION_BASE_URL', 'https://www.virustotal.com/api/v3/'),
        'openai_api_key' => env('OPENAI_API_KEY'),
    ],

    'stripe'=>[
        'model' => App\Models\User::class,
        'stripe_key' => env('STRIPE_KEY'),
        'stripe_secret' => env('STRIPE_SECRET'),
        'webhook_secret'=>env('STRIPE_WEBHOOK_SECRET')
    ],


    'node' => env("BROWSERSHOT_NODE_PATH"),
    'npm'  => env("BROWSERSHOT_NPM_PATH"),
    'app_env' => env("APP_ENV"),

];
