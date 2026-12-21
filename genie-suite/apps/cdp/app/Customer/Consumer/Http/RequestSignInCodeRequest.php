<?php

namespace App\Customer\Consumer\Http;

use App\Customer\Api\TakesMemberPhone;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The customer asks for a code to sign in with the phone they typed (consumer contract §3.1, ADR-030).
 */
final class RequestSignInCodeRequest extends FormRequest
{
    use TakesDeviceId;
    use TakesMemberPhone;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /**
             * The customer's phone, E.164 or as they typed it.
             *
             * @example +60123456789
             */
            'phone' => ['required', 'string', 'max:30'],
        ];
    }
}
