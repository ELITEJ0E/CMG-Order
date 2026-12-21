<?php

namespace App\Customer\Consumer\Http;

use App\Customer\Otp\OtpChallenge;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A code sent to the customer's phone to sign in with.
 *
 * @mixin OtpChallenge
 */
final class SignInCodeResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            /** Send it back with the code. */
            'challenge_id' => $this->id,
            /** The last four digits of the phone, to show the customer, e.g. "••• 6789". */
            'sent_to' => OtpChallenge::mask((string) $this->phone),
            /** The code works once, until then, with 5 tries. */
            'expires_at' => $this->expires_at->toIso8601ZuluString(),
        ];
    }
}
