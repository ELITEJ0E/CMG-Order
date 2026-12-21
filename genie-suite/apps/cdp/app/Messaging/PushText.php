<?php

namespace App\Messaging;

/**
 * A push as it is sent (slice 9c, D4): its title and body, the brand filled in.
 */
final readonly class PushText
{
    public function __construct(public string $title, public string $body) {}
}
