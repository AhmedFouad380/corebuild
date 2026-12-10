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
        'key' => env('POSTMARK_API_KEY'),
    ],

    // Claude API for drawing analysis (phase 4d). Prices are USD per million tokens, used to
    // record what each analysis cost; update them if Anthropic's pricing changes.
    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY'),
        'base_url' => env('ANTHROPIC_BASE_URL'),
        'model' => env('ANTHROPIC_TAKEOFF_MODEL', 'claude-opus-5-5'),
        'effort' => env('ANTHROPIC_TAKEOFF_EFFORT', 'high'),
        'max_upload_mb' => 20,
        'prices' => [
            'input' => 4.00,
            'output' => 20.00,
            'cache_write' => 5.00,      // 5-minute cache
            'cache_write_1h' => 8.00,   // 1-hour cache (the conversation's)
            'cache_read' => 0.20,
        ],
        // Engineer replies allowed in one analysis conversation (each costs a Claude call).
        'max_replies' => 10,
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

];
