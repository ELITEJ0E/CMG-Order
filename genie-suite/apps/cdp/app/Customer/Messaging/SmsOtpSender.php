<?php

namespace App\Customer\Messaging;

use App\Customer\Otp\OtpChallenge;
use App\Customer\Otp\OtpChallenges;
use App\Customer\Otp\OtpPurpose;
use App\Customer\Otp\OtpSender;
use App\Http\Api\ApiProblem;
use App\Messaging\SmsText;
use Illuminate\Support\Facades\Log;

/**
 * Sends one-time codes through Genie's SMS gateways (slice 9). A code is not marketing: no `RM0`, no opt-out line and
 * no consent check, and it is not a Delivery, so it never counts towards a Broadcast.
 */
final readonly class SmsOtpSender implements OtpSender
{
    public function __construct(private SmsGateways $gateways) {}

    public function send(string $phone, string $code, OtpChallenge $challenge): void
    {
        $minutes = OtpChallenges::TTL_MINUTES;
        // A sign-in code is the customer's alone; one for joining at the counter, or for a new number on their account,
        // is read out to the staff helping them (HITL 61), so it says to whom, and only them.
        $text = SmsText::of(match ($challenge->purpose) {
            OtpPurpose::SignIn => "Your verification code is {$code}. It expires in {$minutes} minutes. Never share it.",
            OtpPurpose::AddMember => "Your code to join as a member is {$code}. Read it out only to the staff member adding you. It expires in {$minutes} minutes.",
            OtpPurpose::ReplacePhone => "Your code to make this your member mobile number is {$code}. Read it out only to the staff member helping you. It expires in {$minutes} minutes.",
        });

        try {
            $outcome = $this->gateways->send(['otp' => new OutgoingSms($phone, $text)])->outcomes['otp'] ?? null;
        } catch (NoGatewayAvailable) {
            $outcome = null;
        }

        if ($outcome?->isAccepted() !== true) {
            Log::warning('An OTP could not be sent.', ['challenge' => $challenge->id, 'failure' => $outcome?->failure ?? 'No SMS gateway took the request.']);

            throw new ApiProblem(503, 'service_unavailable', 'The code could not be sent. Try again later.');
        }
    }
}
