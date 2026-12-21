<?php

namespace App\Customer\Otp;

use Illuminate\Support\Facades\Log;

/**
 * Writes each code to the `otp` log (storage/logs/otp.log), for dev and tests, then hands it to the next sender if
 * there is one: in dev, the SMS gateways, so the fake gateway shows it on the Fake phone. The app never makes it in
 * production.
 */
final readonly class LogOtpSender implements OtpSender
{
    public function __construct(private ?OtpSender $then = null) {}

    public function send(string $phone, string $code, OtpChallenge $challenge): void
    {
        Log::channel('otp')->info("OTP {$code} for challenge {$challenge->id}", [
            'tenant_id' => $challenge->tenant_id,
            'purpose' => $challenge->purpose->value,
            'sent_to' => OtpChallenge::mask($phone),
        ]);

        $this->then?->send($phone, $code, $challenge);
    }
}
