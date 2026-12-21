<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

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

    'recaptcha' => [
    'secret' => env('RECAPTCHA_SECRET'),
    'bypass_token' => env('RECAPTCHA_BYPASS_TOKEN'),
    ],

    'pilkb' => [
    'kenaikan_pangkat' => [
        'url'   => env('PILKB_KP_URL'),
        'token' => env('PILKB_KP_TOKEN'),
    ],
    'pensiun' => [
        'url'   => env('PILKB_PN_URL'),
        'token' => env('PILKB_PN_TOKEN'),
    ],
    'timeout'       => (int) env('PILKB_TIMEOUT', 10),
    'periode_tahun' => (int) env('PILKB_PERIODE_TAHUN', date('Y')),
    ],

];
