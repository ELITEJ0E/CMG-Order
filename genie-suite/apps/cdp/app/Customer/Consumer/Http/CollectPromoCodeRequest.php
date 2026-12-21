<?php

namespace App\Customer\Consumer\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A promo code the Member typed in the app's code-entry box (ADR-050).
 */
final class CollectPromoCodeRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /**
             * As the Member typed it: case, spaces and dashes are ignored.
             *
             * @example teatime50
             */
            'code' => ['required', 'string', 'max:40'],
        ];
    }
}
