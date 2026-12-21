<?php

namespace App\Customer\Pos\Http;

use App\Customer\Loyalty\ProgrammeVersion;
use App\Customer\Loyalty\Tier;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ProgrammeVersion
 */
final class LoyaltyProgrammeResource extends JsonResource
{
    public static $wrap = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            /**
             * While it is `inactive`, POS hides points: nothing is earned. Points are not spent at the till.
             */
            'status' => $this->enabled ? 'active' : 'inactive',
            /**
             * Goes up with every change that starts; 0 before the Tenant's first programme starts. A change staff
             * set to start on a later day shows here from 00:00 that day (Malaysian time), not before, and a numbered
             * change they cancelled never does, so a number may be skipped.
             */
            'version' => $this->version,
            /**
             * Points per RM1 of `totals.collected`, before the tier multiplier, rounded down per order. `channels`: the
             * order channels whose orders earn (HITL 37), of `pos` (the till's orders, whatever channel it names them,
             * but `app`), `app` and `mini_program`; empty while the Tenant has turned earning on spend off. An order in
             * another earns nothing, so POS shows no points to earn on it.
             *
             * @var array{points_per_ringgit: float, channels: list<'pos'|'mini_program'|'app'>}
             */
            'earn' => ['points_per_ringgit' => (float) $this->points_per_ringgit, 'channels' => $this->earn_on ? $this->earn_channels : []],
            /**
             * Lowest first. A Member reaches the highest tier whose `qualifying_points_from` their qualifying points
             * reach: each order's points at the base rate, without a tier's multiplier, over the `tier_counting` period.
             * `multiplier_bp` is in basis points: 12500 is 1.25×. `perk` is what the tier gives in a few words to show
             * Members, or null when it has none.
             *
             * @var list<array{code: string, name: string, rank: int, multiplier_bp: int, qualifying_points_from: int, perk: string|null}>
             */
            'tiers' => array_map(fn (Tier $tier): array => [
                'code' => $tier->code,
                'name' => $tier->name,
                'rank' => $this->rank($tier) + 1,
                'multiplier_bp' => $tier->multiplierBp,
                'qualifying_points_from' => $tier->fromPoints,
                'perk' => $tier->perk,
            ], $this->tierList()),
            /**
             * How tiers are counted, for POS's labels. `period`: `rolling_12` (the 12 months up to the day) or
             * `calendar_year` (the higher of last year and this year so far). `review`: `monthly`, `quarterly` or
             * `yearly`, on the first of the month, quarter or year, once a Member's tier is 12 months old. `move_down`:
             * `one_tier` at a time or straight to the tier they `qualified` for.
             *
             * @var array{period: 'rolling_12'|'calendar_year', review: 'monthly'|'quarterly'|'yearly', move_down: 'one_tier'|'qualified'}
             */
            'tier_counting' => [
                'period' => $this->tier_period->value,
                'review' => $this->tier_review->value,
                'move_down' => $this->tier_move_down->value,
            ],
            /**
             * What the Tenant's Members call points (HITL 36): `one` for 1, `many` for any other number, such as
             * "point" and "points", or "bean" and "beans". For every label a Member reads beside a number of points.
             *
             * @var array{one: string, many: string}
             */
            'points_name' => ['one' => $this->points_name_one, 'many' => $this->points_name_many],
            /**
             * Points expire `months` after the business day they were earned on; null when they never do.
             *
             * @var array{months: int}|null
             */
            'expiry' => $this->expiry_months === null ? null : ['months' => $this->expiry_months],
        ];
    }
}
