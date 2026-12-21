<?php

namespace App\Customer\Pos\Http;

use App\Customer\Api\TakesMemberPhone;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Genie POS looks a customer up at the till (contract §3.1).
 */
final class LookupMemberRequest extends FormRequest
{
    use TakesMemberPhone;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /**
             * The customer's phone, E.164 or as the cashier typed it.
             *
             * @example +60123456789
             */
            'phone' => ['required', 'string', 'max:30'],
            /** @example OUT-12 */
            'outlet_id' => ['required', 'string', 'max:100'],
        ];
    }
}
