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

    'torob' => [
        'challenge_cooldown_seconds' => (int) env('TOROB_CHALLENGE_COOLDOWN_SECONDS', 3600),
        'request_timeout' => (int) env('TOROB_REQUEST_TIMEOUT', 20),
        'node_binary' => env('TOROB_NODE_BINARY', 'node'),
        'own_shop_names' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('TOROB_OWN_SHOP_NAMES', 'ستارگان,ستارگان رز جنوب,ستاره گان,setaregan'))
        ))),
    ],

];
