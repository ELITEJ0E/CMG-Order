<?php

namespace App\Customer\Content;

use App\Customer\Consumer\ConsumerClient;

/**
 * Where a banner or pop-up shows (D6): the Mobile App, a native app, or the Mini Program, a web page in the phone's
 * browser. Each is a consumer API client's.
 */
enum ContentPlatform: string
{
    case App = 'app';
    case Mini = 'mini';

    public static function of(ConsumerClient $client): self
    {
        return match ($client) {
            ConsumerClient::MobileApp => self::App,
            ConsumerClient::MiniProgram => self::Mini,
        };
    }

    /** The column that says an item shows here. */
    public function column(): string
    {
        return "on_{$this->value}";
    }
}
