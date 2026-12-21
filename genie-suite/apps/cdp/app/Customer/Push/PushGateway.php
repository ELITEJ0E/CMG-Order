<?php

namespace App\Customer\Push;

use App\Messaging\PushText;

/**
 * One push provider behind an adapter (slice 9c, D21): FCM or APNs. Genie's credentials, from the Mobile App
 * Backend's team, send for every Tenant (D6). A token works with its own provider only, so there is no failover (D12).
 */
interface PushGateway
{
    /** The key in `PUSH_GATEWAYS`, e.g. `fcm`. */
    public function name(): string;

    /**
     * Sends one push to each phone. Every key gets an outcome: a provider that cannot be reached answers
     * `unavailable` for each phone, so the caller tries them again later.
     *
     * @param  array<string, PushTarget>  $targets  by the caller's key
     * @param  array<string, string>  $data  what the app reads when the push is tapped (D15)
     * @return array<string, PushOutcome> by the same keys
     */
    public function send(PushText $push, array $data, array $targets): array;
}
