<?php

namespace App\Customer\Consumer\Http;

use App\Customer\Api\TakesMemberSignUp;
use App\Customer\Consumer\ConsumerClient;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Validator;

/**
 * The customer signs in with the code sent to their phone (consumer contract §3.1, ADR-030), with the outlet and the
 * consent they left ticked under the privacy notice (ADR-023), which sign up a phone that is no Member's yet. In the
 * app, a friend's referral code may come with them (D5).
 */
final class SignInRequest extends FormRequest
{
    use TakesDeviceId;
    use TakesMemberSignUp;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /** From the code's request. */
            'challenge_id' => ['required', 'uuid'],
            /**
             * The 6 digits the customer typed.
             *
             * @example 482913
             */
            'code' => ['required', 'string', 'regex:/^\d{6}$/'],
            // The phone is the code's.
            ...Arr::except($this->signUpRules(), 'phone'),
            /** The mobile app only: whether the customer allows push notifications, asked by the phone itself (slice 9c, D3). Left out, it is not given. The mini program must leave it out. */
            'consent.push' => ['sometimes', 'boolean'],
            /**
             * The mobile app only: the referral code of the friend who invited the customer (D5). A new Member joins as
             * their referral; an existing Member signs in as before. Codes are 8 letters and digits; spaces, dashes and
             * case are ignored. The mini program must leave it out.
             *
             * @example K7M2QX9P
             */
            'referral_code' => ['sometimes', 'nullable', 'string', 'max:20'],
        ];
    }

    public function referralCode(): ?string
    {
        return $this->filled('referral_code') ? $this->string('referral_code')->toString() : null;
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->has('consent.push') && ConsumerClient::of($this) !== ConsumerClient::MobileApp) {
                $validator->errors()->add('consent.push', 'Only the mobile app asks for push consent.');
            }

            if (! $this->filled('referral_code') || $validator->errors()->has('referral_code')) {
                return;
            }

            if (ConsumerClient::of($this) !== ConsumerClient::MobileApp) {
                $validator->errors()->add('referral_code', 'Only the mobile app takes referral codes.');
            }
        }];
    }
}
