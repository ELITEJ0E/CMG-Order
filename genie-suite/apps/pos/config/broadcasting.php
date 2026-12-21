<?php

/*
 * Broadcasting (B9): Reverb nudges an outlet's devices on its private channel `outlet.{outletId}` when its change
 * feed or table leases move (App\Sync\FeedNotifier). Devices still poll: a nudge only says "read again".
 */
return [

    'default' => env('BROADCAST_CONNECTION', 'null'),

    'connections' => [

        // The app's Reverb server, `php artisan reverb:start` (config/reverb.php): where events are sent.
        'reverb' => [
            'driver' => 'reverb',
            'key' => env('REVERB_APP_KEY'),
            'secret' => env('REVERB_APP_SECRET'),
            'app_id' => env('REVERB_APP_ID'),
            'options' => [
                'host' => env('REVERB_HOST'),
                'port' => env('REVERB_PORT', 443),
                'scheme' => env('REVERB_SCHEME', 'https'),
                'useTLS' => env('REVERB_SCHEME', 'https') === 'https',
            ],
            'client_options' => [
                // Guzzle client options: https://docs.guzzlephp.org/en/stable/request-options.html
            ],
        ],

        'log' => [
            'driver' => 'log',
        ],

        'null' => [
            'driver' => 'null',
        ],

    ],

];
