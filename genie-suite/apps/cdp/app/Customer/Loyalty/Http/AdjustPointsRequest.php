<?php

namespace App\Customer\Loyalty\Http;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Staff add points to a Member or take some, saying why (U2): the reason one of v1.1's (`member.html` `act('points')`),
 * kept on the ledger entry and in the Change Log as it reads.
 */
final class AdjustPointsRequest extends FormRequest
{
    /** The reasons staff choose from, in the dialog's order (`AdjustPointsDialog.vue` lists the same). */
    public const array REASONS = ['Points missed on an offline order', 'Service recovery', 'Duplicate points reversed', 'Other'];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'points' => ['required', 'integer', 'not_in:0', 'between:-1000000,1000000'],
            'note' => ['required', 'string', Rule::in(self::REASONS)],
        ];
    }

    public function attributes(): array
    {
        return ['points' => __('points'), 'note' => __('reason')];
    }

    public function messages(): array
    {
        return ['note.*' => __('Choose a reason from the list.')];
    }
}
