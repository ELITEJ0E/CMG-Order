<?php

namespace App\Customer\Consumer\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The signed-in Member who exchanges points for a Reward (slice 13d).
 */
final class ExchangeRewardRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /** The `sub` of the customer's Member Token. */
            'member_id' => ['required', 'uuid'],
        ];
    }
}
