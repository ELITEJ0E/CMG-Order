<?php

namespace App\Customer\Messaging;

use App\Messaging\GatewayUnavailable;

/**
 * One SMS provider behind an adapter (slice 9, B1). Genie's own account sends for every Tenant (D1).
 */
interface SmsGateway
{
    /** The key in `SMS_GATEWAYS` and on each Delivery, e.g. `isms`. */
    public function name(): string;

    /** What one part costs on this gateway, in sen (D8). */
    public function ratePerPart(): string;

    /**
     * Sends each message to its phone, in one request: each may have its own text (slice 9d, D6), all in one
     * encoding. A number the gateway refuses on its own is a refused outcome; a request it does not take at all
     * (unreachable, a 5xx, an account problem) throws, so the chain tries the next gateway (D11).
     *
     * @param  array<string, OutgoingSms>  $messages  by the caller's key
     * @return array<string, SmsOutcome> by the same keys
     *
     * @throws GatewayUnavailable
     */
    public function send(array $messages): array;
}
