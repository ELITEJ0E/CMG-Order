<?php

namespace App\Customer\Api;

use App\Customer\Members\Channel;
use Illuminate\Foundation\Http\FormRequest;

/**
 * What a customer gives to sign up, at the Genie POS till or in the mini program: their phone, name and email, the
 * outlet, and their consent on every channel, ticked by default under the privacy notice (ADR-023).
 *
 * @mixin FormRequest
 */
trait TakesMemberSignUp
{
    use TakesMemberPhone;

    /**
     * @return array<string, mixed>
     */
    protected function signUpRules(): array
    {
        return [
            /**
             * The customer's phone, E.164 or as typed.
             *
             * @example +60123456789
             */
            'phone' => ['required', 'string', 'max:30'],
            /** @example Aina */
            'first_name' => ['nullable', 'string', 'max:100'],
            /** Needed for consent to email. */
            'email' => ['nullable', 'string', 'email', 'max:255'],
            /**
             * Where the customer signed up.
             *
             * @example OUT-12
             */
            'outlet_id' => ['required', 'string', 'max:100'],
            /** Every channel, as the customer left it ticked. Each is ticked by default under the privacy notice; the customer may untick any. Email may be ticked with no email given: the consent covers the details they give, and nothing is emailed until there is an address (R4). */
            'consent' => ['required', 'array'],
            'consent.sms' => ['required', 'boolean'],
            'consent.email' => ['required', 'boolean'],
            'consent.whatsapp' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array{first_name: string|null, email: string|null}
     */
    public function profile(): array
    {
        return [
            'first_name' => $this->filled('first_name') ? $this->string('first_name')->trim()->toString() : null,
            'email' => $this->filled('email') ? $this->string('email')->trim()->toString() : null,
        ];
    }

    /**
     * The channels the customer left ticked. Push is sent by the mobile app only (slice 9c); left out, it is not given.
     *
     * @return list<Channel>
     */
    public function granted(): array
    {
        return array_values(array_filter(Channel::cases(), fn (Channel $channel): bool => $this->boolean("consent.{$channel->value}")));
    }
}
