<?php

namespace App\Customer\Messaging;

use App\Messaging\SmsText;

/**
 * One SMS to one phone. Each number of a request has its own text, since every marketing SMS ends with its Member's
 * own opt-out link (slice 9d, D6).
 */
final readonly class OutgoingSms
{
    /**
     * @param  string  $phone  normalised (60123456789)
     */
    public function __construct(public string $phone, public SmsText $text) {}
}
