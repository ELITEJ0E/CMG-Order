<?php

namespace App\Customer\Members\Http;

use App\Customer\Members\Channel;
use App\Customer\Members\MalaysianPhone;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Add Member's details (HITL 61), the same in both steps: the mobile, the optional name, email and birthday, and the
 * channels staff ticked. Confirming also sends the code's challenge and the code the customer read out.
 */
final class AddMemberRequest extends FormRequest
{
    /** The channels Add Member asks about: those a sign-up away from the app asks about, so never push. */
    public const array CHANNELS = [Channel::Sms, Channel::Email, Channel::Whatsapp];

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
        $confirming = $this->routeIs('members.add.confirm');

        return [
            'phone' => [
                'required',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value) || MalaysianPhone::mobile($value) !== $value) {
                        $fail(__('Enter a Malaysian mobile number, such as 012-345 6789.'));
                    }
                },
            ],
            'name' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'birthday' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:today'],
            'consent' => ['present', 'array'],
            'consent.*' => ['distinct', Rule::in(array_map(fn (Channel $channel): string => $channel->value, self::CHANNELS))],
            ...$confirming ? [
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
            'name.*' => __('Use at most 100 characters.'),
            'email.*' => __('Enter a valid email address.'),
            'birthday.*' => __('Enter a date of birth that is not in the future.'),
            'consent.*' => __('Choose the channels from the list.'),
            'challenge.*' => __('Send the code again.'),
            'code.*' => __('Enter the 6-digit code from the SMS.'),
        ];
    }

    /** The normalised mobile. */
    public function phone(): string
    {
        return $this->string('phone')->toString();
    }

    /**
     * The profile a new Member gets: the name whole as the first name, as Import Members does (HITL 67).
     *
     * @return array{first_name: string|null, email: string|null, birthday: string|null}
     */
    public function profile(): array
    {
        $trim = fn (string $key): ?string => ($value = trim((string) $this->input($key, ''))) === '' ? null : $value;

        return ['first_name' => $trim('name'), 'email' => $trim('email'), 'birthday' => $trim('birthday')];
    }

    /**
     * @return list<Channel>
     */
    public function granted(): array
    {
        return array_values(array_map(fn (string $value): Channel => Channel::from($value), (array) $this->input('consent', [])));
    }
}
