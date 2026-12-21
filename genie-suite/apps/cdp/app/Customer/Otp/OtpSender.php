<?php

namespace App\Customer\Otp;

/**
 * Delivers a one-time code to a Member's phone (slice 13b, D5). The SMS or WhatsApp provider comes later; until then
 * LogOtpSender writes the code to the `otp` log.
 */
interface OtpSender
{
    /**
     * @param  string  $phone  normalised, e.g. 60123456789
     */
    public function send(string $phone, string $code, OtpChallenge $challenge): void;
}
