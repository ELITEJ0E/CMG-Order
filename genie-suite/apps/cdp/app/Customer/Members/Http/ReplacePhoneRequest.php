<?php

namespace App\Customer\Members\Http;

use App\Customer\Members\MalaysianPhone;
use App\Customer\Members\Member;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Replace Mobile Number's new number (CDP v1.1 gaps W6), the same in both steps: a Malaysian mobile other than the
 * Member's own. Confirming also sends the code's challenge and the code the Member read out.
 */
final class ReplacePhoneRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $phone = $this->input('phone');

        if (is_string($phone) && MalaysianPhone::mobile($phone) !== null) {
            $this->merge(['phone' => MalaysianPhone::mobile($phone)]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Member $member */
        $member = $this->route('member');

        return [
            'phone' => [
                'required',
                function (string $attribute, mixed $value, Closure $fail) use ($member): void {
                    if (! is_string($value) || MalaysianPhone::mobile($value) !== $value) {
                        $fail(__('Enter a Malaysian mobile number, such as 012-345 6789.'));
                    } elseif ($value === $member->phone) {
                        $fail(__('This is the number on the account now. Enter the new one.'));
                    }
                },
            ],
            ...$this->routeIs('members.phone.confirm') ? [
                'challenge' => ['required', 'uuid'],
                'code' => ['required', 'digits:6'],
            ] : [],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'phone.required' => __('Enter a Malaysian mobile number, such as 012-345 6789.'),
            'challenge.*' => __('Send the code again.'),
            'code.*' => __('Enter the 6-digit code from the SMS.'),
        ];
    }

    /** The normalised new mobile. */
    public function phone(): string
    {
        return $this->string('phone')->toString();
    }
}
