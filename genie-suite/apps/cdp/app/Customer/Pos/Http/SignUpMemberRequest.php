<?php

namespace App\Customer\Pos\Http;

use App\Customer\Api\TakesMemberSignUp;
use App\Customer\Members\SignUpOrigin;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Genie POS signs a customer up at the till, with the consent recorded there on every channel (contract §3.2,
 * ADR-023).
 */
final class SignUpMemberRequest extends FormRequest
{
    use TakesMemberSignUp;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...$this->signUpRules(),
            /** The staff member at the till who signed the customer up. */
            'asked_by' => ['required', 'array'],
            /** @example STF-4 */
            'asked_by.pos_staff_id' => ['required', 'string', 'max:100'],
        ];
    }

    public function askedBy(): SignUpOrigin
    {
        return SignUpOrigin::pos($this->string('outlet_id')->toString(), $this->string('asked_by.pos_staff_id')->toString());
    }
}
