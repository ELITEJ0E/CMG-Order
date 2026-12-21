<?php

namespace App\Http\Requests;

use App\Services\Dashboard\BusinessDay;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Today's Brief's demo Generate: the trading day the brief is written from.
 * Today at the latest, since a later day has no trading yet.
 */
class GenerateDailyBriefRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'closing_date' => [
                'required',
                'date_format:Y-m-d',
                'before_or_equal:'.BusinessDay::today()->toDateString(),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'closing_date.before_or_equal' => __('Pick today or an earlier day.'),
        ];
    }
}
