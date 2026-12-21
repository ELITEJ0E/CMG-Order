<?php

return [

    /*
    | The Genie POS API (/api/v1).
    */
    'pos_api' => [
        // Per Tenant, across every outlet: about 20 requests a second.
        'requests_per_minute' => (int) env('CDP_POS_API_REQUESTS_PER_MINUTE', 1200),
    ],

    /*
    | The consumer API (/api/v1/consumer), for the mini program's backend (slice 13a).
    */
    'consumer_api' => [
        // Per Tenant, for the mini program's backend across all its customers.
        'requests_per_minute' => (int) env('CDP_CONSUMER_API_REQUESTS_PER_MINUTE', 1200),
    ],

    /*
    | Member Tokens (ADR-030): what a Sign-in returns, a JWT signed with this ES256 key. MEMBER_TOKEN_PRIVATE_KEY holds
    | the PEM in production; without it, the key is read from the file `php artisan member-tokens:key` writes. While a
    | key is rotated, MEMBER_TOKEN_PREVIOUS_PUBLIC_KEY (PEM) is published too, until the old tokens expire.
    */
    'member_tokens' => [
        'private_key' => env('MEMBER_TOKEN_PRIVATE_KEY'),
        'private_key_path' => storage_path('member-token.key'),
        'previous_public_key' => env('MEMBER_TOKEN_PREVIOUS_PUBLIC_KEY'),
        // How long a token lasts, by the client it is for: no longer than that client keeps a customer signed in.
        'mini_program_hours' => (int) env('MEMBER_TOKEN_MINI_PROGRAM_HOURS', 12),
        'mobile_app_days' => (int) env('MEMBER_TOKEN_MOBILE_APP_DAYS', 30),
    ],

    /*
    | Test Phones (ADR-030): phones with a fixed code, so an integration signs in and spends points without a real
    | phone. Nothing is sent to them, and they are not rate limited. `OTP_TEST_PHONES=+60100000001=123456,...`. The CDP
    | refuses to start in production with any.
    */
    'otp' => [
        'test_phones' => array_reduce(
            array_filter(array_map('trim', explode(',', (string) env('OTP_TEST_PHONES', '')))),
            fn (array $phones, string $pair): array => [...$phones, trim(strstr($pair, '=', true) ?: $pair) => trim(substr((string) strstr($pair, '='), 1))],
            [],
        ),
    ],

    /*
    | SMS (slice 9): Genie's gateways, in order of preference, with failover (D2, D11). `fake` stands in until there
    | is an account (D14): it accepts everything and keeps the messages for the dev-only Fake phone screen, and is
    | refused in production. Rates are sen per SMS part (D8).
    */
    'sms' => [
        'gateways' => array_values(array_filter(array_map('trim', explode(',', (string) env('SMS_GATEWAYS', 'fake'))))),
        'isms' => [
            'url' => env('ISMS_URL', 'https://www.isms.com.my/isms_send_json.php'),
            'username' => env('ISMS_USERNAME'),
            'password' => env('ISMS_PASSWORD'),
            // A registered alphanumeric sender ID, up to 11 characters; iSMS's own number when empty.
            'sender_id' => env('ISMS_SENDER_ID'),
            'rate' => (string) env('ISMS_RATE_SEN', '8'),
            // Part of the delivery report URL set in the iSMS account: iSMS does not sign its reports.
            'webhook_token' => env('ISMS_WEBHOOK_TOKEN'),
        ],
        'fake' => [
            'rate' => (string) env('FAKE_SMS_RATE_SEN', '8'),
        ],
        // Where each marketing SMS's opt-out link points (slice 9d, D4): `{base}/o/{code}`. A short domain that
        // serves the CDP's /o leaves staff more of the SMS; the CDP's own address when empty.
        'opt_out_link_base' => env('OPT_OUT_LINK_BASE'),
    ],

    /*
    | Push (slice 9c): `fake` stands in for both providers until the Mobile App Backend's team provides Genie's
    | credentials (D6), and is refused in production; there, `fcm,apns`. Each phone goes to its own token's provider
    | (D21). The FCM service account is the JSON file Firebase gives, and the APNs key the `.p8` file Apple gives.
    */
    'push' => [
        'gateways' => array_values(array_filter(array_map('trim', explode(',', (string) env('PUSH_GATEWAYS', 'fake'))))),
        'fcm' => [
            'project_id' => env('FCM_PROJECT_ID'),
            'service_account' => env('FCM_SERVICE_ACCOUNT_PATH'),
        ],
        'apns' => [
            'key_id' => env('APNS_KEY_ID'),
            'team_id' => env('APNS_TEAM_ID'),
            'key' => env('APNS_KEY_PATH'),
            'bundle_id' => env('APNS_BUNDLE_ID'),
        ],
    ],

    /*
    | WhatsApp (CDP prototype v1.1, K2b): `fake` stands in for a WhatsApp Business provider until one is chosen, and is
    | refused in production. Its Meta reviews a template a while after it is submitted, so Waiting shows in dev.
    */
    'whatsapp' => [
        'gateway' => env('WHATSAPP_GATEWAY', 'fake'),
        'fake' => [
            'review_seconds' => (int) env('FAKE_WHATSAPP_REVIEW_SECONDS', 30),
            // Each delivered message, in sen (prototype: RM0.38), and Meta's limit on Members messaged in any 24 hours.
            'rate' => (string) env('FAKE_WHATSAPP_RATE_SEN', '38'),
            'daily_limit' => (int) env('FAKE_WHATSAPP_DAILY_LIMIT', 10000),
            'report_seconds' => (int) env('FAKE_WHATSAPP_REPORT_SECONDS', 5),
        ],
    ],

    /*
    | Banners and Pop-ups (D6): the disk their images are kept on, whose files' URLs the apps show to everyone. `public`
    | is storage/app/public, served at APP_URL/storage once `php artisan storage:link` has run.
    */
    'content' => [
        'disk' => env('CONTENT_DISK', 'public'),
    ],

    /*
    | The top bar's Export as Excel (App\Export\BuildWorkbook): written on the `exports` queue, which stops a job after
    | `timeout` seconds; an export and its file are kept `keep_hours`, then pruned (WorkbookExport).
    */
    'export' => [
        'timeout' => (int) env('CDP_EXPORT_TIMEOUT', 300),
        'keep_hours' => (int) env('CDP_EXPORT_KEEP_HOURS', 24),
    ],
];
