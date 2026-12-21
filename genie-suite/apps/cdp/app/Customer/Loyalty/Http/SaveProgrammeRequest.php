<?php

namespace App\Customer\Loyalty\Http;

use App\Customer\BusinessDay;
use App\Customer\Loyalty\LoyaltyChannel;
use App\Customer\Loyalty\ProgrammeVersion;
use App\Customer\Loyalty\TierMoveDown;
use App\Customer\Loyalty\TierPeriod;
use App\Customer\Loyalty\TierReview;
use App\Customer\Loyalty\TierRewardKind;
use App\Customer\Vouchers\Voucher;
use Carbon\CarbonImmutable;
use Closure;
use Genie\Auth\Access\Entitlement;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Staff's loyalty settings (D9): what Members call points (HITL 36), the base rate, the tiers with their rewards and
 * perks (HITL 40) and how they are counted (HITL 35), expiry, and
 * points-to-cash with its rate (slice 13b), where Members earn and spend points and how much of an order points may
 * pay (HITL 37), and the day they start (HITL 39): today, or a later day, at most a year ahead. Thresholds are in qualifying points, amounts in sen and multipliers in basis points, as they are stored; the
 * page converts them.
 */
final class SaveProgrammeRequest extends FormRequest
{
    public const MAX_TIERS = 6;

    /** The longest name for points, as the column keeps it. */
    public const MAX_NAME = 20;

    /** The longest perk Members read beside a tier (HITL 40). */
    public const MAX_PERK = 120;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
            'points_per_ringgit' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:100'],
            'tiers' => ['required', 'array', 'min:1', 'max:'.self::MAX_TIERS],
            'tiers.*.code' => ['required', 'string', 'regex:/^[A-Z][A-Z0-9_]{0,29}$/', 'distinct'],
            'tiers.*.name' => ['required', 'string', 'max:50', 'distinct:ignore_case'],
            'tiers.*.from_points' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'tiers.*.multiplier_bp' => ['required', 'integer', 'min:1', 'max:100000'],
            // A tier's rewards (HITL 40): Vouchers by ID, checked against the Tenant's in after().
            'tiers.*.reward_up' => ['nullable', 'integer', 'min:1'],
            'tiers.*.reward_birthday' => ['nullable', 'integer', 'min:1'],
            'tiers.*.reward_monthly' => ['nullable', 'integer', 'min:1'],
            // Plain words Members read beside the tier, as the points' name.
            'tiers.*.perk' => ['nullable', 'string', 'max:'.self::MAX_PERK, 'not_regex:/[<>{}]/'],
            'tier_period' => ['required', Rule::enum(TierPeriod::class)],
            'tier_review' => ['required', Rule::enum(TierReview::class)],
            'tier_move_down' => ['required', Rule::enum(TierMoveDown::class)],
            // Plain words Members read in a sentence, never markup or a placeholder.
            'points_name_one' => ['required', 'string', 'max:'.self::MAX_NAME, 'not_regex:/[<>{}]/'],
            'points_name_many' => ['required', 'string', 'max:'.self::MAX_NAME, 'not_regex:/[<>{}]/'],
            'expiry_months' => ['nullable', 'integer', 'min:1', 'max:120'],
            'redemption_points' => ['required', 'integer', 'min:1', 'max:100000'],
            'redemption_unit' => ['required', 'integer', 'min:1', 'max:100000'],
            'minimum_units' => ['required', 'integer', 'min:1', 'max:1000'],
            'points_to_cash' => ['required', 'boolean'],
            // Where Members earn and spend (HITL 37), by order channel.
            'earn_on' => ['required', 'boolean'],
            'earn_channels' => ['present', 'array'],
            'earn_channels.*' => ['string', 'distinct', Rule::in(array_map(fn (LoyaltyChannel $channel): string => $channel->value, LoyaltyChannel::EARNING))],
            'spend_channels' => ['present', 'array'],
            'spend_channels.*' => ['string', 'distinct', Rule::in(array_map(fn (LoyaltyChannel $channel): string => $channel->value, LoyaltyChannel::SPENDING))],
            'spend_max_share' => ['required', 'integer', 'min:1', 'max:100'],
            'points_to_voucher' => ['required', 'boolean'],
            'starts_on' => [
                'nullable',
                'date_format:Y-m-d',
                'after_or_equal:'.BusinessDay::today()->toDateString(),
                'before_or_equal:'.BusinessDay::today()->addDays(ProgrammeVersion::MAX_DAYS_AHEAD)->toDateString(),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'points_name_one.required' => __('Add a name for one point.'),
            'points_name_many.required' => __('Add a name for many points.'),
            'points_name_one.not_regex' => __('Use letters and words only.'),
            'points_name_many.not_regex' => __('Use letters and words only.'),
            'spend_max_share.*' => __('Enter a share from 1 to 100.'),
            'tiers.*.perk.max' => __('Keep the perk to :max characters.', ['max' => self::MAX_PERK]),
            'tiers.*.perk.not_regex' => __('Use letters and words only.'),
            'starts_on.after_or_equal' => __('Choose today or a later day.'),
            'starts_on.before_or_equal' => __('Choose a day within a year.'),
        ];
    }

    /**
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                // At least one place to earn, or to spend, that the Tenant has: one only the Mobile App has counts
                // for nothing without it.
                if ($this->boolean('earn_on') && $this->offered($this->input('earn_channels')) === []) {
                    $validator->errors()->add('earn_channels', __('Choose at least one place to earn, or turn off earning on spend.'));
                }

                if ($this->boolean('points_to_cash') && $this->offered($this->input('spend_channels')) === []) {
                    $validator->errors()->add('spend_channels', __('Choose at least one place to spend points as cash.'));
                }

                $tiers = $this->input('tiers');

                if ((int) $tiers[0]['from_points'] !== 0) {
                    $validator->errors()->add('tiers.0.from_points', __('The first tier starts from 0 points, so every Member has a tier.'));
                }

                foreach (array_slice($tiers, 1, null, true) as $index => $tier) {
                    if ((int) $tier['from_points'] <= (int) $tiers[$index - 1]['from_points']) {
                        $validator->errors()->add("tiers.{$index}.from_points", __('Each tier starts from more than the one before.'));
                    }

                    if ((int) $tier['multiplier_bp'] < (int) $tiers[$index - 1]['multiplier_bp']) {
                        $validator->errors()->add("tiers.{$index}.multiplier_bp", __('Each tier earns at least as much as the one before.'));
                    }
                }

                $this->checkRewards($validator, $tiers);
            },
        ];
    }

    /**
     * Each tier's rewards are the Tenant's Vouchers, not ended: a new choice is one that can be issued now, and one
     * already saved for the tier may stay, so a Voucher paused or out of copies since never blocks a save (the editor
     * says it can't be given). Everyone starts at the first tier, so it has nothing on reaching it.
     *
     * @param  array<int, array<string, mixed>>  $tiers
     */
    private function checkRewards(Validator $validator, array $tiers): void
    {
        $saved = collect((ProgrammeVersion::waiting() ?? ProgrammeVersion::current())->tierList())->keyBy('code');
        $chosen = [];

        foreach ($tiers as $index => $tier) {
            foreach (TierRewardKind::cases() as $kind) {
                $id = $tier["reward_{$kind->value}"] ?? null;

                if ($id !== null) {
                    $chosen[(int) $id][] = ["tiers.{$index}.reward_{$kind->value}", $saved->get((string) $tier['code'])?->reward($kind) === (int) $id];
                }
            }
        }

        if (isset($tiers[0]['reward_up'])) {
            $validator->errors()->add('tiers.0.reward_up', __('Every Member starts at the first tier, so it has no reward on reaching it.'));
        }

        $vouchers = Voucher::query()->live()->whereKey(array_keys($chosen))->get()->keyBy('id');

        foreach ($chosen as $id => $fields) {
            $voucher = $vouchers->get($id);

            foreach ($fields as [$field, $unchanged]) {
                if ($voucher === null) {
                    $validator->errors()->add($field, __('Choose one of your Vouchers that has not ended.'));
                } elseif (! $unchanged && ! $voucher->isIssuable()) {
                    $validator->errors()->add($field, (string) $voucher->notIssuableReason());
                }
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        return [
            'enabled' => $this->boolean('enabled'),
            'points_per_ringgit' => (string) $this->input('points_per_ringgit'),
            'tiers' => array_map(fn (array $tier): array => [
                'code' => (string) $tier['code'],
                'name' => trim((string) $tier['name']),
                'from_points' => (int) $tier['from_points'],
                'multiplier_bp' => (int) $tier['multiplier_bp'],
                'reward_up' => isset($tier['reward_up']) ? (int) $tier['reward_up'] : null,
                'reward_birthday' => isset($tier['reward_birthday']) ? (int) $tier['reward_birthday'] : null,
                'reward_monthly' => isset($tier['reward_monthly']) ? (int) $tier['reward_monthly'] : null,
                'perk' => filled($tier['perk'] ?? null) ? trim((string) $tier['perk']) : null,
            ], array_values($this->input('tiers'))),
            'tier_period' => (string) $this->input('tier_period'),
            'tier_review' => (string) $this->input('tier_review'),
            'tier_move_down' => (string) $this->input('tier_move_down'),
            'points_name_one' => trim((string) $this->input('points_name_one')),
            'points_name_many' => trim((string) $this->input('points_name_many')),
            'expiry_months' => $this->filled('expiry_months') ? $this->integer('expiry_months') : null,
            'redemption_points' => $this->integer('redemption_points'),
            'redemption_unit' => $this->integer('redemption_unit'),
            'minimum_units' => $this->integer('minimum_units'),
            'points_to_cash' => $this->boolean('points_to_cash'),
            'spend_max_share' => $this->integer('spend_max_share'),
            'spend_channels' => self::inOrder($this->input('spend_channels'), LoyaltyChannel::SPENDING),
            'earn_on' => $this->boolean('earn_on'),
            'earn_channels' => self::inOrder($this->input('earn_channels'), LoyaltyChannel::EARNING),
            'points_to_voucher' => $this->boolean('points_to_voucher'),
        ];
    }

    /**
     * The channels the Tenant has among those chosen: the Mobile App's only with the Mobile App.
     *
     * @param  list<string>  $chosen
     * @return list<string>
     */
    private function offered(array $chosen): array
    {
        $mobileApp = Gate::allows(Entitlement::MobileApp->value);

        return array_values(array_filter($chosen, fn (string $channel): bool => $mobileApp || ! LoyaltyChannel::from($channel)->needsMobileApp()));
    }

    /**
     * The channels chosen, in the order the settings show them, so the same choice is the same setting.
     *
     * @param  list<string>  $chosen
     * @param  list<LoyaltyChannel>  $order
     * @return list<string>
     */
    private static function inOrder(array $chosen, array $order): array
    {
        return array_values(array_filter(array_map(fn (LoyaltyChannel $channel): string => $channel->value, $order), fn (string $channel): bool => in_array($channel, $chosen, true)));
    }

    /**
     * The business day the settings start on, null for now.
     */
    public function startsOn(): ?CarbonImmutable
    {
        return $this->filled('starts_on') ? CarbonImmutable::parse((string) $this->input('starts_on')) : null;
    }
}
