<?php

namespace App\Customer\Consumer\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The signed-in Member a reward shop is listed for (slice 13d).
 */
final class RewardShopRequest extends FormRequest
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
