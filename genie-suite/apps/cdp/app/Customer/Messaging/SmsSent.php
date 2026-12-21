<?php

namespace App\Customer\Messaging;

/**
 * What the chain did with one request: the gateway that took it, its rate, and each number's outcome.
 */
final readonly class SmsSent
{
    /**
     * @param  array<string, SmsOutcome>  $outcomes
     */
    public function __construct(public string $gateway, public string $ratePerPart, public array $outcomes) {}
}
