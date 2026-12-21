<?php

namespace App\Customer\Loyalty\Http;

use App\Customer\Loyalty\TierPeriod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The tiers being drafted, for Who Would Move (HITL 40): each tier's code (none for a new one) and its threshold in
 * qualifying points, and the period they are counted on. Only what places a Member; the rest is checked on save.
 */
final class PreviewTiersRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'tiers' => ['required', 'array', 'min:1', 'max:'.SaveProgrammeRequest::MAX_TIERS],
            'tiers.*.code' => ['nullable', 'string', 'max:30'],
            'tiers.*.from_points' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'tier_period' => ['required', Rule::enum(TierPeriod::class)],
        ];
    }

    /**
     * @return list<array{code: string|null, from_points: int}>
     */
    public function draft(): array
    {
        return array_map(fn (array $tier): array => [
            'code' => isset($tier['code']) && $tier['code'] !== '' ? (string) $tier['code'] : null,
            'from_points' => (int) $tier['from_points'],
        ], array_values($this->input('tiers')));
    }

    public function period(): TierPeriod
    {
        return TierPeriod::from((string) $this->input('tier_period'));
    }
}
