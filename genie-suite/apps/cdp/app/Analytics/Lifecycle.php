<?php

namespace App\Analytics;

use App\Tenancy\TenantNotSet;
use App\Warehouse\LifecycleHistory;
use App\Warehouse\MemberFacts;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;

/**
 * Where the current Tenant's Members stand and how that is changing (slice 12; Member Trends, CDP hi-fi
 * `lifecycle.html`): each Lifecycle Stage over a period, and the flows in it. Totals only, never a Member.
 */
final readonly class Lifecycle
{
    /** The Second-Order Rate counts a second order this many days from joining. */
    public const SECOND_ORDER_DAYS = 30;

    public function __construct(
        private LifecycleHistory $history,
        private MemberFacts $facts,
        private AppUse $use,
    ) {}

    /**
     * Each stage's Members on the last day of each of the period's points (HITL 54), on its last day and on the day
     * before it.
     *
     * @return array{stages: list<array<string, mixed>>}
     *
     * @throws TenantNotSet
     */
    public function stages(Period $period): array
    {
        [$from, $to] = $period->span();
        $rows = $this->history->daily()
            ->whereBetween('business_date', [$from->toDateString(), $to->toDateString()])
            ->orderBy('business_date')
            ->get(['business_date', 'stage', 'members']);

        $trend = $period->trend();
        $byStage = $rows->groupBy('stage')->map(fn (Collection $days): Collection => $days->pluck('members', 'business_date'));
        $total = $byStage->sum(fn (Collection $days): int => (int) $days->get($period->end->toDateString(), 0));

        return [
            'stages' => array_map(function (Stage $stage) use ($byStage, $trend, $period, $total): array {
                $days = $byStage->get($stage->value, collect());
                $members = (int) $days->get($period->end->toDateString(), 0);

                return [
                    'key' => $stage->value,
                    'members' => $members,
                    'share' => $total === 0 ? null : $members / $total,
                    'previous' => $period->dayBefore() === null ? null : (int) $days->get($period->dayBefore()->toDateString(), 0),
                    'trend' => $trend->map(fn (CarbonImmutable $from, CarbonImmutable $to): int => (int) $days->get($to->toDateString(), 0)),
                ];
            }, Stage::cases()),
        ];
    }

    /**
     * Member Trends' flows (CDP hi-fi `lifecycle.html`), each in the period and the one before it (null when that is
     * cut): New Members, added up point by point (HITL 54); the Second-Order Rate, the share of the Members who joined with a second
     * order within 30 days of joining, of those who joined 30 days before the dates, so each has had the 30 days; and
     * the Acquisition Funnel's orders, Members' orders and Members who ordered, and with the Mobile App the App Users
     * among them (HITL 14).
     *
     * New Members and the Second-Order Rate follow the outlets picked, by where each Member joined (HITL 16); the
     * funnel is the brand's, as the prototype draws it.
     *
     * @param  bool  $app  whether the Tenant has the Mobile App: without it the funnel has no App Users
     * @param  list<string>|null  $outlets  the joining outlets to count; null for every Member
     * @return array{newMembers: array{now: int, was: int|null, series: list<int>}, secondOrderRate: array{now: float|null, was: float|null, joined: int, series: list<float|null>}, funnel: array{orders: int, memberOrders: int, members: int, appUsers: int|null}}
     *
     * @throws TenantNotSet
     */
    public function trends(Period $period, bool $app, ?array $outlets = null): array
    {
        $start = $period->start();
        $previous = $period->previous();
        [$from, $to] = $period->span();
        $joined = $this->facts->profiles()->newQuery()
            ->fromSub($this->joins($from, $to, $outlets), 'joins')
            ->groupBy('joined_on')
            ->selectRaw('joined_on, count(*) as members')
            ->pluck('members', 'joined_on')
            ->map(fn (mixed $members): int => (int) $members);
        $days = collect(range(0, (int) $start->diffInDays($period->end)))->map(fn (int $day): string => $start->addDays($day)->toDateString());
        $orders = $this->history->orders()
            ->whereBetween('business_date', [$start->toDateString(), $period->end->toDateString()])
            ->selectRaw('coalesce(sum(orders), 0) as orders, coalesce(sum(member_orders), 0) as member_orders')
            ->first();
        $people = $this->use->totals($start, $period->end);

        return [
            'newMembers' => [
                'now' => $days->sum(fn (string $day): int => $joined->get($day, 0)),
                'was' => $previous === null ? null : $joined->filter(fn (int $members, string $day): bool => $period->previousHolds($day))->sum(),
                'series' => $period->trend()->fold($joined->all(), 0, fn (int $sum, int $members): int => $sum + $members),
            ],
            'secondOrderRate' => [
                ...$this->secondOrders($start, $period->end, $outlets),
                'was' => $previous === null ? null : $this->secondOrders($previous[0], $previous[1], $outlets)['now'],
                'series' => $this->secondOrderSeries($period, $outlets),
            ],
            'funnel' => [
                'orders' => (int) $orders->orders,
                'memberOrders' => (int) $orders->member_orders,
                'members' => $people['members'],
                'appUsers' => $app ? $people['appUsers'] : null,
            ],
        ];
    }

    /**
     * Of the Members who joined SECOND_ORDER_DAYS before the dates (so each has had them all), how many, and the share
     * who placed a second order within SECOND_ORDER_DAYS of joining (their joining day's order is the first).
     *
     * @param  list<string>|null  $outlets
     * @return array{now: float|null, joined: int}
     *
     * @throws TenantNotSet
     */
    private function secondOrders(CarbonImmutable $from, CarbonImmutable $to, ?array $outlets): array
    {
        $row = $this->facts->profiles()->newQuery()
            ->fromSub($this->secondOrderCohort($from, $to, $outlets), 'cohort')
            ->selectRaw('count(*) as joined, count(*) filter (where second) as second')
            ->first();
        $count = (int) $row->joined;

        return ['now' => $count === 0 ? null : (int) $row->second / $count, 'joined' => $count];
    }

    /**
     * The Second-Order Rate at each point of the period's trend (v1.1 `cards-lifecycle.js` `sSo`): each point judges the
     * Members who joined SECOND_ORDER_DAYS before its days, as the card judges the period's. Null where none joined.
     *
     * @param  list<string>|null  $outlets
     * @return list<float|null>
     *
     * @throws TenantNotSet
     */
    private function secondOrderSeries(Period $period, ?array $outlets): array
    {
        // Each joining day's Members, keyed by the day they are judged on: SECOND_ORDER_DAYS after it.
        $byDay = $this->facts->profiles()->newQuery()
            ->fromSub($this->secondOrderCohort($period->start(), $period->end, $outlets), 'cohort')
            ->groupBy('joined_on')
            ->selectRaw('joined_on, count(*) as joined, count(*) filter (where second) as second')
            ->get()
            ->mapWithKeys(fn (object $row): array => [
                CarbonImmutable::parse($row->joined_on)->addDays(self::SECOND_ORDER_DAYS)->toDateString() => [(int) $row->joined, (int) $row->second],
            ])
            ->all();
        $points = $period->trend()->fold($byDay, [0, 0], fn (array $sum, array $day): array => [$sum[0] + $day[0], $sum[1] + $day[1]]);

        return array_map(fn (array $point): ?float => $point[0] === 0 ? null : $point[1] / $point[0], $points);
    }

    /**
     * The Members the Second-Order Rate judges in the dates: those who joined SECOND_ORDER_DAYS before each day, with
     * whether they placed a second order within SECOND_ORDER_DAYS of joining. One row each: `member_id`, `joined_on`,
     * `second`.
     *
     * @param  list<string>|null  $outlets  only Members who joined at these outlets (HITL 16); null for every Member
     *
     * @throws TenantNotSet
     */
    public function secondOrderCohort(CarbonImmutable $from, CarbonImmutable $to, ?array $outlets = null): Builder
    {
        $joined = $this->facts->profiles()
            ->whereBetween('joined_on', [$from->subDays(self::SECOND_ORDER_DAYS)->toDateString(), $to->subDays(self::SECOND_ORDER_DAYS)->toDateString()])
            ->when($outlets !== null, fn (Builder $query) => $query->whereIn('joined_outlet_id', $outlets))
            ->select('member_id', 'joined_on');

        // Each of them with their orders from the day they joined to SECOND_ORDER_DAYS after.
        return $this->facts->profiles()->newQuery()
            ->fromSub($joined, 'joined')
            ->leftJoinSub($this->facts->daily(), 'daily', fn (JoinClause $join) => $join
                ->on('daily.member_id', '=', 'joined.member_id')
                ->whereColumn('daily.business_date', '>=', 'joined.joined_on')
                ->whereRaw('daily.business_date <= joined.joined_on + '.self::SECOND_ORDER_DAYS))
            ->groupBy('joined.member_id', 'joined.joined_on')
            ->selectRaw('joined.member_id, joined.joined_on, coalesce(sum(daily.visits), 0) >= 2 as second');
    }

    /**
     * The Members who joined in the dates, as the stage history counts them (the day their first stage began), each
     * with the day: New Members wherever they show, on a card or day by day. With outlets picked, only the Members who
     * joined at them (HITL 16); a Member who joined with no outlet (in the app) counts only under every outlet. A
     * Member brought in by Import Members never counts (HITL 65): they joined in the system the Tenant used before,
     * and an import of thousands on one day is no one joining. One row each: `member_id`, `joined_on`.
     *
     * @param  list<string>|null  $outlets
     *
     * @throws TenantNotSet
     */
    public function joins(CarbonImmutable $from, CarbonImmutable $to, ?array $outlets = null): Builder
    {
        $profile = MemberFacts::PROFILE;
        $firsts = $this->history->stages()->groupBy('member_id')->selectRaw('member_id, min(started_on) as joined_on');

        return $this->facts->profiles()
            ->joinSub($firsts, 'first', 'first.member_id', '=', "{$profile}.member_id")
            ->whereBetween('first.joined_on', [$from->toDateString(), $to->toDateString()])
            ->where("{$profile}.join_source", '<>', 'import')
            ->when($outlets !== null, fn (Builder $query) => $query->whereIn("{$profile}.joined_outlet_id", $outlets))
            ->select("{$profile}.member_id", 'first.joined_on');
    }
}
