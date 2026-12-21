<?php

namespace App\Customer\Rewards\Http;

use App\Customer\BusinessDay;
use App\Customer\Loyalty\ProgrammeVersion;
use App\Customer\Loyalty\Tier;
use App\Customer\Rewards\Reward;
use App\Customer\Vouchers\Voucher;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A Reward as staff save it (slice 13d, D6): a Voucher that can still be issued, chosen once, its price in points, the
 * Tiers whose Members can exchange it or null for every Member (slice 13e, D10), and what the shop shows, the
 * Voucher's own name and description when left blank. Optional limits (HITL 45): how many times one Member can
 * exchange it, and its last day to redeem, from today to its Voucher's last day; a last day already saved may stay.
 */
final class SaveRewardRequest extends FormRequest
{
    public const int MAX_POINTS = 1_000_000;

    public const int MAX_REDEMPTIONS_PER_MEMBER = 999;

    protected function prepareForValidation(): void
    {
        $trimmed = fn (mixed $value): mixed => is_string($value) && trim($value) !== '' ? trim($value) : null;

        $this->merge([
            'name' => $trimmed($this->input('name')),
            'description' => $trimmed($this->input('description')),
            'redeem_until' => $trimmed($this->input('redeem_until')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'points' => ['required', 'integer', 'min:1', 'max:'.self::MAX_POINTS],
            'name' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:500'],
            'active' => ['required', 'boolean'],
            // Null for every Member; otherwise at least one of the programme's Tiers now (D9).
            'tiers' => ['nullable', 'array', 'min:1'],
            'tiers.*' => ['required', 'string', 'distinct', Rule::in(array_map(fn (Tier $tier): string => $tier->code, ProgrammeVersion::current()->tierList()))],
            'redemptions_per_member' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_REDEMPTIONS_PER_MEMBER],
            'redeem_until' => ['nullable', 'date_format:Y-m-d', function (string $attribute, mixed $value, Closure $fail): void {
                $voucher = Voucher::query()->find($this->reward()->voucher_id ?? $this->integer('voucher_id'));

                // A Voucher with no last day lasts until paused: a direct one, which a Reward never offers (ADR-049).
                if ($voucher?->valid_until !== null && $value > $voucher->valid_until->toDateString()) {
                    $fail(__('Choose a day no later than the Voucher\'s last day, :day.', ['day' => $voucher->valid_until->format('j M Y')]));
                } elseif ($value < BusinessDay::today()->toDateString() && $value !== $this->reward()?->redeem_until?->toDateString()) {
                    $fail(__('Choose today or a later day.'));
                }
            }],
        ];

        if ($this->reward() !== null) {
            return $rules;
        }

        return [
            ...$rules,
            'voucher_id' => ['required', 'integer', function (string $attribute, mixed $value, Closure $fail): void {
                $voucher = Voucher::query()->find($value);

                if ($voucher === null || ! $voucher->isIssuable()) {
                    $fail(__('Choose a Voucher that has not ended or expired.'));
                }
            }],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'tiers.min' => __('Tick at least one Tier, or offer it to every Member.'),
            'tiers.*.in' => __('One of the ticked Tiers is no longer in the loyalty programme.'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rewardAttributes(): array
    {
        $voucher = Voucher::query()->findOrFail($this->reward()->voucher_id ?? $this->integer('voucher_id'));

        return [
            'voucher_id' => $voucher->id,
            'points' => $this->integer('points'),
            'name' => $this->input('name') ?? $voucher->name,
            'description' => $this->input('description') ?? $voucher->description,
            'active' => $this->boolean('active'),
            'tiers' => $this->has('tiers') && $this->input('tiers') !== null ? array_values($this->input('tiers')) : null,
            'redemptions_per_member' => $this->input('redemptions_per_member') === null ? null : $this->integer('redemptions_per_member'),
            'redeem_until' => $this->input('redeem_until'),
        ];
    }

    private function reward(): ?Reward
    {
        $reward = $this->route('reward');

        return $reward instanceof Reward ? $reward : null;
    }
}
