<?php

namespace App\Customer\Loyalty;

use App\Customer\BusinessDay;
use App\Customer\CustomerDatabase;
use App\Customer\Members\Member;
use App\Customer\Moments\MomentKind;
use App\Customer\Moments\Moments;
use App\Customer\Orders\PosOrder;
use App\Customer\Vouchers\VoucherSettings;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Members' tiers (D2, HITL 35): their qualifying points in the period the programme counts decide it. A Member moves up
 * on the order that takes them over a threshold, keeps a tier for 12 months from reaching it, and is then reviewed on
 * the programme's next review day, and may move down. Callers hold the Member's MemberPoints lock.
 */
final class MemberTiers
{
    public function __construct(private readonly Moments $moments) {}

    /**
     * The Member's qualifying points on the day: the most they have in any of the period's windows (one for 12 months
     * rolling; last year and this year so far for the calendar year).
     */
    public function qualifying(string $memberId, ProgrammeVersion $programme, CarbonImmutable $today, ?string $exceptOrder = null): int
    {
        return max(array_map(fn (array $window): int => $this->pointsIn($memberId, $window, $exceptOrder), $programme->tier_period->windows($today)));
    }

    /**
     * The qualifying points the Member still needs to reach the tier: those the period's growing window lacks, or 0
     * once any window reaches it.
     */
    public function toReach(string $memberId, ProgrammeVersion $programme, Tier $tier, CarbonImmutable $today): int
    {
        if ($this->qualifying($memberId, $programme, $today) >= $tier->fromPoints) {
            return 0;
        }

        return max(0, $tier->fromPoints - $this->pointsIn($memberId, $programme->tier_period->growing($today)));
    }

    /**
     * Qualifying points over the business days (R12): each order's base points, at the base rate of the version in
     * force when it was completed, rounded down per order as points are (D1). An order earns them on what it collected
     * less what was refunded, and less what cash vouchers paid unless the Tenant lets those count (ADR-041); a voided
     * order none. They count whether or not loyalty was on, so turning it on places Members by what they spent.
     *
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}  $window
     */
    private function pointsIn(string $memberId, array $window, ?string $exceptOrder = null): int
    {
        return (int) $this->orders($window)
            ->where('member_id', $memberId)
            ->when($exceptOrder, fn ($query, string $posOrderId) => $query->where('pos_order_id', '!=', $posOrderId))
            ->selectRaw('coalesce(sum('.$this->points().'), 0) as points')
            ->value('points');
    }

    /**
     * Every Member's qualifying points on the day, as pointsIn() counts them, for Who Would Move (HITL 40): a query of
     * `member_id` and `points`, with a row for each Member who has any order in the period's windows.
     */
    public function qualifyingAll(TierPeriod $period, CarbonImmutable $today): QueryBuilder
    {
        $windows = array_map(fn (array $window): QueryBuilder => $this->orders($window)
            ->whereNotNull('member_id')
            ->groupBy('member_id')
            ->selectRaw('member_id, sum('.$this->points().') as points')
            ->toBase(), $period->windows($today));
        $union = array_shift($windows);

        foreach ($windows as $window) {
            $union->unionAll($window);
        }

        return CustomerDatabase::connection()->query()->fromSub($union, 'windows')->groupBy('member_id')->selectRaw('member_id, max(points) as points');
    }

    /**
     * The Members within `$percent` % of their next tier on the day (K8a), each with that tier's code: the qualifying
     * points they still need to reach it, as toReach() counts them, are no more than `$percent` % of its threshold.
     * Each Member is on their tier, or, without one, the tier their points give. Anonymised Members are left out.
     *
     * @return list<array{member_id: string, tier: string}>
     */
    public function nearNext(ProgrammeVersion $programme, int $percent, CarbonImmutable $today): array
    {
        $above = array_slice($programme->tierList(), 1);

        if ($above === []) {
            return [];
        }

        $nearFrom = fn (Tier $tier): int => (int) ceil($tier->fromPoints * (100 - $percent) / 100);
        $growing = $this->orders($programme->tier_period->growing($today))
            ->whereNotNull('member_id')
            ->groupBy('member_id')
            ->selectRaw('member_id, sum('.$this->points().') as points')
            ->toBase();

        $rows = Member::query()
            ->joinSub($growing, 'growing', 'growing.member_id', '=', 'members.id')
            ->leftJoinSub($this->qualifyingAll($programme->tier_period, $today), 'qualifying', 'qualifying.member_id', '=', 'members.id')
            ->leftJoin('member_points', fn ($join) => $join->on('member_points.member_id', '=', 'members.id')->on('member_points.tenant_id', '=', 'members.tenant_id'))
            ->where('growing.points', '>=', min(array_map($nearFrom, $above)))
            ->orderBy('members.id')
            ->toBase()
            ->get(['members.id', 'growing.points', 'qualifying.points as qualifying', 'member_points.tier']);

        $near = [];

        foreach ($rows as $row) {
            $current = $programme->tier($row->tier) ?? $programme->tierFor((int) $row->qualifying);
            $next = $programme->nextTier($current);

            if ($next !== null && (int) $row->qualifying < $next->fromPoints && (int) $row->points >= $nearFrom($next)) {
                $near[] = ['member_id' => $row->id, 'tier' => $next->code];
            }
        }

        return $near;
    }

    /**
     * The orders that count over the business days: not voided.
     *
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}  $window
     * @return Builder<PosOrder>
     */
    private function orders(array $window): Builder
    {
        return PosOrder::query()
            ->whereNull('voided_at')
            ->whereBetween('business_date', [$window[0]->toDateString(), $window[1]->toDateString()]);
    }

    /**
     * An order's base points, in SQL: on what it collected less what was refunded, and less what cash vouchers paid
     * unless the Tenant lets those count (ADR-041), at the base rate in hundredths of the version in force when it was
     * completed (1 point per RM1 before the first), rounded down.
     */
    private function points(): string
    {
        $earnable = app(VoucherSettings::class)->pointsOnCashVouchers()
            ? 'greatest(0, pos_orders.collected - pos_orders.refunded)'
            : 'greatest(0, pos_orders.collected - pos_orders.refunded - pos_orders.cash_voucher_paid)';
        $rate = 'coalesce((select round(versions.points_per_ringgit * 100)::bigint from loyalty_programme_versions as versions'
            .' where versions.tenant_id = pos_orders.tenant_id and versions.starts_at <= pos_orders.completed_at'
            .' and not exists (select 1 from loyalty_programme_cancellations as cancelled where cancelled.tenant_id = versions.tenant_id and cancelled.version = versions.version)'
            .' order by versions.version desc limit 1), 100)';

        return "({$earnable})::bigint * {$rate} / 10000";
    }

    /**
     * The tier the Member earns at under the programme: theirs, or, when they have none yet or the programme no
     * longer has it, the one their points give (R11).
     */
    public function tierOf(MemberPoints $account, ProgrammeVersion $programme, ?string $exceptOrder = null): Tier
    {
        return $programme->tier($account->tier)
            ?? $programme->tierFor($this->qualifying($account->member_id, $programme, BusinessDay::today(), $exceptOrder));
    }

    /**
     * After an order counts: the Member moves up if their points now reach a higher tier.
     */
    public function moveUp(MemberPoints $account, ProgrammeVersion $programme): void
    {
        $today = BusinessDay::today();
        $reached = $programme->tierFor($this->qualifying($account->member_id, $programme, $today));
        $current = $programme->tier($account->tier);

        if ($current !== null && $programme->rank($reached) <= $programme->rank($current)) {
            return;
        }

        $this->change($account, $programme, $reached, $account->tier !== null && $current === null ? TierChangeReason::Programme : TierChangeReason::Reached, $today);
    }

    /**
     * The review, run daily: a Member whose tier the programme no longer has gets the tier their points give now; one
     * whose 12 months were up by the programme's latest review day gets the tier their points give, kept for another 12
     * months. Moving down one tier at a time, a Member whose points don't reach even the tier below is reviewed again
     * on the next review day.
     */
    public function review(MemberPoints $account, ProgrammeVersion $programme, CarbonImmutable $today): void
    {
        $current = $programme->tier($account->tier);
        $reached = $programme->tierFor($this->qualifying($account->member_id, $programme, $today));

        if ($current === null) {
            $this->change($account, $programme, $reached, TierChangeReason::Programme, $today);

            return;
        }

        if ($account->tier_review_on === null || $account->tier_review_on->toDateString() > $programme->tier_review->lastOnOrBefore($today)->toDateString()) {
            return;
        }

        if ($reached->code === $current->code) {
            $account->forceFill(['tier_review_on' => $today->addMonthsNoOverflow(ProgrammeVersion::TIER_MONTHS)->toDateString()])->save();

            return;
        }

        $to = $programme->rank($reached) < $programme->rank($current) && $programme->tier_move_down === TierMoveDown::OneTier
            ? $programme->tierBelow($current) ?? $reached
            : $reached;

        $this->change($account, $programme, $to, TierChangeReason::Review, $today);

        if ($to->code !== $reached->code) {
            // Still above the tier their points give: the next review day takes them down another.
            $account->forceFill(['tier_review_on' => $programme->tier_review->nextAfter($today)->toDateString()])->save();
        }
    }

    /**
     * Change Tier (HITL 62): staff move the Member to the tier, which counts as reached today, for 12 months, as any
     * tier does: an order that reaches a higher one moves them up, and the first review day 12 months on decides after
     * that.
     */
    public function set(MemberPoints $account, Tier $to, User $by, string $note): TierChange
    {
        return $this->change($account, ProgrammeVersion::current(), $to, TierChangeReason::Staff, BusinessDay::today(), ['user_id' => $by->id, 'note' => $note]);
    }

    /**
     * @param  array{user_id?: int, note?: string}  $attributes
     */
    private function change(MemberPoints $account, ProgrammeVersion $programme, Tier $to, TierChangeReason $reason, CarbonImmutable $today, array $attributes = []): TierChange
    {
        $from = $programme->tier($account->tier);

        $change = TierChange::query()->create([
            'member_id' => $account->member_id,
            'from_tier' => $account->tier,
            'to_tier' => $to->code,
            'reason' => $reason,
            'recorded_at' => now(),
            ...$attributes,
        ]);

        $account->forceFill([
            'tier' => $to->code,
            'tier_reached_on' => $today->toDateString(),
            'tier_review_on' => $today->addMonthsNoOverflow(ProgrammeVersion::TIER_MONTHS)->toDateString(),
        ])->save();

        // A tier with a reward on reaching it (HITL 40): queued on the Customer API's own queue, whose job row commits
        // with the change, and given if the change is a reaching; the daily run makes up one a job missed.
        if ($to->rewardUp !== null) {
            GiveTierReward::dispatch($change->tenant_id, $change->id);
        }

        // Reaching a higher tier, by an order or by staff, is a Moment an Automation acts on (K8a), with the rule a
        // reward on reaching it follows (TierRewards::giveUp), and a first tier above the lowest counting as reached.
        $upward = $reason !== TierChangeReason::Programme && ($change->from_tier === null
            ? $programme->rank($to) > 0
            : $from !== null && $programme->rank($to) > $programme->rank($from));

        if ($upward) {
            $this->moments->record($change->tenant_id, $change->member_id, MomentKind::TierUp, now(), $to->code);
        }

        return $change;
    }
}
