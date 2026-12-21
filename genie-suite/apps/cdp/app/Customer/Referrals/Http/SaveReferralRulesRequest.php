<?php

namespace App\Customer\Referrals\Http;

use App\Customer\Loyalty\ProgrammeVersion;
use App\Customer\Referrals\ReferralCheck;
use App\Customer\Referrals\Referrals;
use App\Customer\Referrals\ReferralTerms;
use App\Customer\Vouchers\Voucher;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * One section of Referral Rules saved from its dialog (CDP prototype v1.1 `referral-rules.html`, Settings Rules S2 and
 * S14): Who Qualifies, Rewards or Limits, checked as the prototype's dialog checks it, the other rules kept as saved. A
 * reward's Voucher must be one that can be given now, unless it was chosen already.
 */
final class SaveReferralRulesRequest extends FormRequest
{
    public const int MAX_MIN_ORDER = 100_000_00;

    public const int MAX_WITHIN_DAYS = 365;

    public const int MAX_POINTS = 100_000;

    public const int MAX_YEARLY_CAP = 1000;

    /** Each section and the rules it saves. */
    public const array SECTIONS = [
        'who' => ['min_tier', 'min_order', 'within_days'],
        'rewards' => ['referrer_reward', 'member_reward'],
        'limits' => ['yearly_cap', 'checks'],
    ];

    public function section(): string
    {
        return (string) $this->route('section');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return match ($this->section()) {
            'who' => [
                'min_tier' => ['nullable', 'string', Rule::in(array_map(fn ($tier): string => $tier->code, ProgrammeVersion::current()->tierList()))],
                'min_order' => ['required', 'integer', 'min:0', 'max:'.self::MAX_MIN_ORDER],
                'within_days' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_WITHIN_DAYS],
            ],
            'rewards' => [
                'referrer_reward' => ['present', 'nullable', 'array'],
                'member_reward' => ['present', 'nullable', 'array'],
                'referrer_reward.kind' => ['required_with:referrer_reward', Rule::in(['voucher', 'points'])],
                'member_reward.kind' => ['required_with:member_reward', Rule::in(['voucher', 'points'])],
                'referrer_reward.voucher_id' => ['required_if:referrer_reward.kind,voucher', 'nullable', 'integer'],
                'member_reward.voucher_id' => ['required_if:member_reward.kind,voucher', 'nullable', 'integer'],
                'referrer_reward.points' => ['required_if:referrer_reward.kind,points', 'nullable', 'integer', 'min:1', 'max:'.self::MAX_POINTS],
                'member_reward.points' => ['required_if:member_reward.kind,points', 'nullable', 'integer', 'min:1', 'max:'.self::MAX_POINTS],
            ],
            default => [
                'yearly_cap' => ['required', 'integer', 'min:1', 'max:'.self::MAX_YEARLY_CAP],
                'checks' => ['required', 'array', 'min:1'],
                'checks.*' => ['distinct', Rule::enum(ReferralCheck::class)],
            ],
        };
    }

    /**
     * The prototype's words for each.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        $points = __('Enter 1 or more :points.', ['points' => ProgrammeVersion::current()->points_name_many]);

        return [
            'referrer_reward.voucher_id.required_if' => __('Choose a voucher for this reward.'),
            'member_reward.voucher_id.required_if' => __('Choose a voucher for this reward.'),
            'referrer_reward.points.required_if' => $points,
            'member_reward.points.required_if' => $points,
            'referrer_reward.points.min' => $points,
            'member_reward.points.min' => $points,
            'checks.required' => __('Choose at least one check against self referrals.'),
            'checks.min' => __('Choose at least one check against self referrals.'),
            'yearly_cap.required' => __('Enter a yearly cap of 1 or more referrals.'),
            'yearly_cap.min' => __('Enter a yearly cap of 1 or more referrals.'),
            'min_order.required' => __('Enter RM 1 or more, or choose No minimum.'),
            'min_order.min' => __('Enter RM 1 or more, or choose No minimum.'),
            'within_days.min' => __('Enter 1 or more days, or choose Unlimited.'),
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            // A minimum is RM 1 or more; 0 is No minimum.
            if ($this->section() === 'who' && $this->integer('min_order') > 0 && $this->integer('min_order') < 100) {
                $validator->errors()->add('min_order', __('Enter RM 1 or more, or choose No minimum.'));
            }

            if ($this->section() !== 'rewards') {
                return;
            }

            $saved = app(Referrals::class)->terms();

            foreach (['referrer_reward' => $saved->referrerReward, 'member_reward' => $saved->memberReward] as $field => $before) {
                $id = $this->input("{$field}.kind") === 'voucher' ? (int) $this->input("{$field}.voucher_id") : null;

                // A Voucher already chosen may stay while it can't be given; the daily run tries it again.
                if ($id === null || $id === $before?->voucherId) {
                    continue;
                }

                $voucher = Voucher::query()->live()->find($id);

                if ($voucher === null || ! $voucher->isOpen() || ! $voucher->isIssuable()) {
                    $validator->errors()->add("{$field}.voucher_id", $voucher?->notIssuableReason() ?? __('That Voucher can\'t be given now.'));
                }
            }
        }];
    }

    /**
     * The rules to save: the saved ones, with this section's as sent.
     */
    public function terms(): ReferralTerms
    {
        $saved = app(Referrals::class)->terms()->toArray();
        $sent = match ($this->section()) {
            'who' => [
                'min_tier' => $this->input('min_tier'),
                'min_order' => $this->integer('min_order'),
                'within_days' => $this->filled('within_days') ? $this->integer('within_days') : null,
            ],
            'rewards' => [
                'referrer_reward' => $this->input('referrer_reward'),
                'member_reward' => $this->input('member_reward'),
            ],
            default => [
                'yearly_cap' => $this->integer('yearly_cap'),
                'checks' => array_values((array) $this->input('checks')),
            ],
        };

        return ReferralTerms::fromArray([...$saved, ...$sent]);
    }
}
