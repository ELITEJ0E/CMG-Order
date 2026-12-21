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

    /*
    |--------------------------------------------------------------------------
    | Genie Mini program
    |--------------------------------------------------------------------------
    | Base URL + default version for a business's live mini program. The portal
    | shows owners the full link: {url}/{business-slug}/{version}/menu
    */
    'genie_mini' => [
        'url' => env('GENIE_MINI_URL', 'http://localhost:8003'),
        'version' => env('GENIE_MINI_VERSION', 'v1'),
    ],

    // Shared key that encrypts payment gateway credentials (same value in portal + api).
    'genie_payments' => [
        'key' => env('GENIE_PAYMENTS_KEY'),
    ],

];
