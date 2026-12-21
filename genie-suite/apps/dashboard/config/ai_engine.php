<?php

/*
 * The AI Engine (CONTEXT.md): the external service that answers Ask Beely's
 * Questions and writes Today's Brief. Laravel calls it with a short-lived
 * bearer for the Tenant (`tenant_bearer`).
 */
return [

    'base_url' => env('AI_ENGINE_BASE_URL'),

    // Ask Beely's Chat: the path a Question goes to, how long one call may
    // take, how long a pending reply may wait before it counts as failed, how
    // often streamed text is saved while it arrives, and how many days of a
    // person's past chats History lists (hi-fi v1.2; 30 is to confirm).
    'chat' => [
        'path' => env('AI_ENGINE_CHAT_PATH', '/ask'),
        'timeout' => (int) env('AI_ENGINE_CHAT_TIMEOUT', 120),
        'max_duration' => (int) env('AI_ENGINE_CHAT_MAX_DURATION', 300),
        'stream_content_throttle_ms' => (int) env('AI_ENGINE_CHAT_STREAM_CONTENT_THROTTLE_MS', 200),
        'history_days' => (int) env('AI_ENGINE_CHAT_HISTORY_DAYS', 30),
    ],

    // Today's Brief: the AI Engine's Daily Business Brief. `demo` adds the
    // card's sample carousel and Generate button, for frontend testing only;
    // `demo_closing_date` is the day Generate offers to write from first (the
    // mock data's last full trading day).
    'daily_brief' => [
        'path' => env('AI_ENGINE_DAILY_BRIEF_PATH', '/business-brief/generate'),
        'timeout' => (int) env('AI_ENGINE_DAILY_BRIEF_TIMEOUT', 180),
        'demo' => (bool) env('AI_ENGINE_DAILY_BRIEF_DEMO', false),
        'demo_closing_date' => env('AI_ENGINE_DAILY_BRIEF_DEMO_CLOSING_DATE', '2026-10-22'),
    ],

    'stream' => [
        'window_seconds' => (int) env('AI_ENGINE_STREAM_WINDOW_SECONDS', 20),
        'poll_interval_ms' => (int) env('AI_ENGINE_STREAM_POLL_INTERVAL_MS', 750),
    ],

    // What the AI Engine reads back at /api/ai/v1 (ADR-042). `per_minute`:
    // cards a minute per Tenant, across all its grants, so one Tenant's agent
    // bursts can't take another's share. Off until AI_DATA_API_PER_MINUTE is
    // set (120 is a starting point, to tune on staging).
    // `send_grant`: each Question and Daily Brief carries a data grant for its
    // Tenant (`data_grant`), which the AI Engine forwards as its bearer. Off
    // until the AI Engine accepts the field: its request models forbid
    // unknown fields (ADR-042 stage 6).
    'data_api' => [
        'per_minute' => filled(env('AI_DATA_API_PER_MINUTE')) ? (int) env('AI_DATA_API_PER_MINUTE') : null,
        'send_grant' => (bool) env('AI_ENGINE_SEND_DATA_GRANT', false),
    ],

    'tenant_bearer' => [
        'signing_secret' => env('AI_ENGINE_TENANT_BEARER_SIGNING_SECRET'),
        'ttl_seconds' => (int) env('AI_ENGINE_TENANT_BEARER_TTL', 300),
    ],

    // Ask Beely's starter questions (App\Services\AiEngine\StarterQuestions):
    // a set for before opening, during trading and after close. The trading
    // hours stand in until the back office supplies each Tenant's own; `demo`
    // adds a switch in the panel to pick the phase, for frontend testing only.
    'starters' => [
        'opens_at' => env('AI_ENGINE_TRADING_OPENS_AT', '10:00'),
        'closes_at' => env('AI_ENGINE_TRADING_CLOSES_AT', '22:00'),
        'demo' => (bool) env('AI_ENGINE_STARTERS_DEMO', false),
    ],

];
