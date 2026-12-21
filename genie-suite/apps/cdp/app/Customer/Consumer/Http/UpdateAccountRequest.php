<?php

namespace App\Customer\Consumer\Http;

use App\Customer\Members\Gender;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The Member's edit of their own profile (K3, slice 13c, R3): any of these fields, each left as it is when left out,
 * and cleared by `null`. Not the phone, which only staff change.
 */
final class UpdateAccountRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /** @example Mei */
            'first_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            /** @example Tan */
            'last_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            /** Clearing it leaves the email consent as it is: nothing is sent without an address. */
            'email' => ['sometimes', 'nullable', 'string', 'email', 'max:255'],
            /** @format date */
            'birthday' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:today'],
            'gender' => ['sometimes', 'nullable', Rule::enum(Gender::class)],
        ];
    }
}
