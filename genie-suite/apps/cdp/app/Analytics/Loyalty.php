<?php

namespace App\Analytics;

use App\Tenancy\TenantNotSet;
use App\Warehouse\LoyaltyHistory;
use App\Warehouse\MemberFacts;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;

/**
 * The current Tenant's loyalty programme in figures (slice 12, D2; CDP hi-fi `rewards.html`, Loyalty Performance): its
 * points issued, used, expired and outstanding, what the outstanding would cost, and its Members, their sales and
 * their points by tier. Totals only, never a Member. The programme's terms come from the Customer API, as
 * ProgrammeTerms::current() gives them, so the figures are judged by the programme as it is now.
 */
final readonly class Loyalty
{
    public function __construct(
        private LoyaltyHistory $history,
        private MemberFacts $facts,
    ) {}

    /**
     * The points, point by point across the period (HITL 54): issued (earned), used (spent) and expired added up over
     * each point, and outstanding at its last day's end with its liability, what it would take off bills if all were spent at the redemption rate (D16). The
     * flows' totals in the period with the staff's adjustments, and the outstanding the day before it (`opening`), so
     * that issued − used − expired + adjusted is the change; the flows in the period before, null when the first order
     * cuts it; and the outstanding on the day before the period, which the stocks compare with, null when cut.
     *
     * @param  array<string, mixed>  $terms  ProgrammeTerms::current()
     * @return array{
     *     series: array{issued: list<int>, used: list<int>, expired: list<int>, outstanding: list<int>, liability: list<int>},
     *     now: array{issued: int, used: int, expired: int, adjusted: int, opening: int, outstanding: int, liability: int},
     *     previous: array{issued: list<int>, used: list<int>, expired: list<int>, outstanding: list<int>, liability: list<int>}|null,
     *     was: array{issued: int, used: int, expired: int}|null,
     *     before: array{outstanding: int, liability: int}|null
     * }
     *
     * @throws TenantNotSet
     */
    public function points(Period $period, array $terms): array
    {
        [$from, $to] = $period->span();
        $rows = $this->history->points()
            ->whereBetween('business_date', [$from->toDateString(), $to->toDateString()])
            ->get(['business_date', 'points_earned', 'points_spent', 'points_expired', 'points_adjusted', 'points_outstanding'])
            ->keyBy(fn (object $row): string => (string) $row->business_date);

        // The cdp_points_daily mart has a row only on a day with a ledger entry; on any other the outstanding is the
        // latest row's before it.
        $outstanding = (int) $this->history->points()
            ->where('business_date', '<', $from->toDateString())
            ->orderByDesc('business_date')
            ->value('points_outstanding');

        return $this->figures($period, $terms, $rows, $outstanding);
    }

    /**
     * One tier's points, as points() gives the programme's (HITL 3 group C, C1, `tier.html`): the points of the
     * Members on the tier on the as-of date, from each Member's points per day, so a Member who moved tier takes
     * their history with them. A Member with no tier recorded is at the lowest, as tiers() counts them.
     *
     * @param  array<string, mixed>  $terms  ProgrammeTerms::current()
     * @return array{
     *     series: array{issued: list<int>, used: list<int>, expired: list<int>, outstanding: list<int>, liability: list<int>},
     *     now: array{issued: int, used: int, expired: int, adjusted: int, opening: int, outstanding: int, liability: int},
     *     previous: array{issued: list<int>, used: list<int>, expired: list<int>, outstanding: list<int>, liability: list<int>}|null,
     *     was: array{issued: int, used: int, expired: int}|null,
     *     before: array{outstanding: int, liability: int}|null
     * }
     *
     * @throws TenantNotSet
     */
    public function tierPoints(Period $period, array $terms, string $tier): array
    {
        [$from, $to] = $period->span();
        $members = $this->tierMembers($period, $terms, $tier);
        $net = 'sum(points_earned - points_redeemed - points_expired + points_adjusted)';
        $daily = fn () => $this->facts->pointsDaily()->whereIn('member_id', $members);

        $outstanding = (int) $daily()->where('business_date', '<', $from->toDateString())->selectRaw("coalesce({$net}, 0) as points")->value('points');
        $rows = $daily()
            ->whereBetween('business_date', [$from->toDateString(), $to->toDateString()])
            ->groupBy('business_date')
            ->orderBy('business_date')
            ->selectRaw("business_date, sum(points_earned) as points_earned, sum(points_redeemed) as points_spent, sum(points_expired) as points_expired, sum(points_adjusted) as points_adjusted, {$net} as points_net")
            ->get();

        // Its outstanding at each day's end, as cdp_points_daily keeps the programme's.
        $running = $outstanding;
        $rows = $rows->mapWithKeys(function (object $row) use (&$running): array {
            $running += (int) $row->points_net;
            $row->points_outstanding = $running;

            return [(string) $row->business_date => $row];
        });

        return $this->figures($period, $terms, $rows, $outstanding);
    }

    /**
     * The figures from the points per day with an entry over the period's span (the period, the compare range and the
     * day before), and the outstanding the day before the first.
     *
     * @param  array<string, mixed>  $terms
     * @param  Collection<string, object>  $rows  by business date: points_earned, points_spent, points_expired, points_adjusted, points_outstanding
     * @return array{
     *     series: array{issued: list<int>, used: list<int>, expired: list<int>, outstanding: list<int>, liability: list<int>},
     *     now: array{issued: int, used: int, expired: int, adjusted: int, opening: int, outstanding: int, liability: int},
     *     previous: array{issued: list<int>, used: list<int>, expired: list<int>, outstanding: list<int>, liability: list<int>}|null,
     *     was: array{issued: int, used: int, expired: int}|null,
     *     before: array{outstanding: int, liability: int}|null
     * }
     */
    private function figures(Period $period, array $terms, Collection $rows, int $outstanding): array
    {
        $start = $period->start();
        $previous = $period->previous();
        [$from, $to] = $period->span();
        $closing = [$from->subDay()->toDateString() => $outstanding];

        for ($day = $from; $day->lte($to); $day = $day->addDay()) {
            $outstanding = (int) ($rows->get($day->toDateString())?->points_outstanding ?? $outstanding);
            $closing[$day->toDateString()] = $outstanding;
        }

        $worth = fn (int $points): int => $this->worth($points, $terms);
        $trend = $period->trend();
        $flow = fn (string $column, bool $before = false): array => $trend->fold($rows->map(fn (object $row): int => (int) $row->{$column})->all(), 0, fn (int $sum, int $points): int => $sum + $points, $before);
        $level = fn (callable $of, bool $before = false): array => $trend->map(fn (CarbonImmutable $from, CarbonImmutable $to): int => $of($closing[$to->toDateString()]), $before);
        $sum = fn (Collection $within, string $column): int => (int) $within->sum($column);
        $inPeriod = $rows->filter(fn (object $row, string $day): bool => $period->holds($day));
        $inPrevious = $previous === null ? null : $rows->filter(fn (object $row, string $day): bool => $period->previousHolds($day));
        $now = $closing[$period->end->toDateString()];
        $dayBefore = $period->dayBefore()?->toDateString();

        return [
            'series' => [
                'issued' => $flow('points_earned'),
                'used' => $flow('points_spent'),
                'expired' => $flow('points_expired'),
                'outstanding' => $level(fn (int $points): int => $points),
                'liability' => $level($worth),
            ],
            'now' => [
                'issued' => $sum($inPeriod, 'points_earned'),
                'used' => $sum($inPeriod, 'points_spent'),
                'expired' => $sum($inPeriod, 'points_expired'),
                'adjusted' => $sum($inPeriod, 'points_adjusted'),
                'opening' => $closing[$start->subDay()->toDateString()],
                'outstanding' => $now,
                'liability' => $worth($now),
            ],
            // The compare range, point N under point N, for a trend chart's dashed line.
            'previous' => $previous === null ? null : [
                'issued' => $flow('points_earned', true),
                'used' => $flow('points_spent', true),
                'expired' => $flow('points_expired', true),
                'outstanding' => $level(fn (int $points): int => $points, true),
                'liability' => $level($worth, true),
            ],
            'was' => $inPrevious === null ? null : [
                'issued' => $sum($inPrevious, 'points_earned'),
                'used' => $sum($inPrevious, 'points_spent'),
                'expired' => $sum($inPrevious, 'points_expired'),
            ],
            'before' => $dayBefore === null ? null : [
                'outstanding' => $closing[$dayBefore],
                'liability' => $worth($closing[$dayBefore]),
            ],
        ];
    }

    /**
     * What the points would take off bills if all were spent at the redemption rate (D16).
     *
     * @param  array<string, mixed>  $terms  ProgrammeTerms::current()
     */
    public function worth(int $points, array $terms): int
    {
        return (int) round($points * $terms['redemptionUnit'] / max(1, $terms['redemptionPoints']));
    }

    /**
     * Members on each tier on the as-of date, in the programme's order, lowest first, with what they spent in the
     * period (`sales`, the amount collected) and the points they hold. A Member with no tier recorded is at the lowest,
     * as the CDP shows them (8a2); a tier the programme no longer has comes last, under its code, with no multiplier.
     *
     * @param  array<string, mixed>  $terms  ProgrammeTerms::current()
     * @return list<array{key: string, label: string, multiplierBp: int|null, members: int, sales: int, points: int}>
     *
     * @throws TenantNotSet
     */
    public function tiers(Period $period, array $terms): array
    {
        $programme = collect($terms['tiers'])->keyBy('code');
        $lowest = $programme->keys()->first();
        $sales = $this->facts->daily()
            ->whereBetween('business_date', [$period->start()->toDateString(), $period->end->toDateString()])
            ->groupBy('member_id')
            ->selectRaw('member_id, sum(collected) as collected');

        $rows = $this->facts->profilesOn($period->end)
            ->leftJoinSub($sales, 'tier_sales', 'tier_sales.member_id', '=', MemberFacts::PROFILE.'.member_id')
            ->groupBy('tier')
            ->selectRaw('tier, count(*) as members, coalesce(sum(tier_sales.collected), 0) as sales, coalesce(sum(points_balance), 0) as points')
            ->get()
            ->groupBy(fn (object $row): string => $row->tier ?? $lowest ?? '')
            ->reject(fn (Collection $group, string $code): bool => $code === '');

        return $programme->keys()->merge($rows->keys()->diff($programme->keys())->sort())
            ->map(fn (string $code): array => [
                'key' => $code,
                'label' => $programme->get($code)['name'] ?? $code,
                'multiplierBp' => $programme->get($code)['multiplierBp'] ?? null,
                'members' => (int) $rows->get($code, collect())->sum('members'),
                'sales' => (int) $rows->get($code, collect())->sum('sales'),
                'points' => (int) $rows->get($code, collect())->sum('points'),
            ])
            ->values()->all();
    }

    /**
     * The Members on the tier on the as-of date, as tiers() counts them: those on it, and with the lowest those with
     * no tier recorded.
     *
     * @param  array<string, mixed>  $terms  ProgrammeTerms::current()
     *
     * @throws TenantNotSet
     */
    private function tierMembers(Period $period, array $terms, string $tier): Builder
    {
        $lowest = $terms['tiers'][0]['code'] ?? null;

        return $this->facts->profilesOn($period->end)
            ->where(fn (Builder $query) => $query->where('tier', $tier)->when($tier === $lowest, fn (Builder $query) => $query->orWhereNull('tier')))
            ->select(MemberFacts::PROFILE.'.member_id');
    }
}
