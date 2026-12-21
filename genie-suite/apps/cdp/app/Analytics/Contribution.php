<?php

namespace App\Analytics;

use App\Tenancy\TenantNotSet;
use App\Warehouse\MemberFacts;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;

/**
 * Member Contribution (CDP hi-fi v1.0 `contribution.html`, `contrib.js`; HITL 3 group A, A3): how much of the business
 * comes from Members, and how Members spend against guests. Its page and its four figure pages (`member-share.html`,
 * `member-sales.html`, `guest-sales.html`, `member-aov.html`) all read this one reading, each point's (a day, a week or a month, HITL 54) and each part's
 * orders and Gross Sales (ADR-039), the Members' own beside, so the cards, the trends and the breakdowns cannot
 * disagree; every figure is worked out from them on the page. Totals only, never a Member.
 *
 * A guest order is one with no Member on it. A tier's figures are its Members' only, by the tier their profile has on
 * the as-of date (the warehouse keeps no history of it), so a tier row's orders and sales are its Members'.
 */
final readonly class Contribution
{
    /** The breakdown's parts: the order's own outlet, channel and type, and the Member's tier. */
    public const PARTS = ['channel', 'orderType', 'outlet', 'tier'];

    public function __construct(
        private OrderSplit $split,
        private MemberFacts $facts,
    ) {}

    /**
     * @param  list<string>|null  $outlets  only these outlets' orders; null for every outlet
     * @return array{
     *     series: list<array{orders: int, memberOrders: int, sales: int, memberSales: int}>,
     *     previous: list<array{orders: int, memberOrders: int, sales: int, memberSales: int}>|null,
     *     now: array{orders: int, memberOrders: int, sales: int, memberSales: int},
     *     before: array{orders: int, memberOrders: int, sales: int, memberSales: int}|null,
     *     breakdown: array<string, list<array{key: string, now: array{orders: int, memberOrders: int, sales: int, memberSales: int}, before: array{orders: int, memberOrders: int, sales: int, memberSales: int}|null}>>,
     * }
     *
     * @throws TenantNotSet
     */
    public function read(Period $period, ?array $outlets): array
    {
        $start = $period->start();
        $previous = $period->previous();

        return [
            ...$this->figures($period, $outlets),
            'breakdown' => collect(self::PARTS)->mapWithKeys(fn (string $part): array => [
                $part => self::rows(
                    $this->parts($part, $start, $period->end, $outlets),
                    $previous === null ? null : $this->parts($part, $previous[0], $previous[1], $outlets),
                ),
            ])->all(),
        ];
    }

    /**
     * The figures without their breakdown: each point's orders and sales against the period before's, and their totals.
     * Home's Member Share of Sales card reads these (CDP hi-fi `home.html`: one card, one definition).
     *
     * @param  list<string>|null  $outlets  only these outlets' orders; null for every outlet
     * @return array{
     *     series: list<array{orders: int, memberOrders: int, sales: int, memberSales: int}>,
     *     previous: list<array{orders: int, memberOrders: int, sales: int, memberSales: int}>|null,
     *     now: array{orders: int, memberOrders: int, sales: int, memberSales: int},
     *     before: array{orders: int, memberOrders: int, sales: int, memberSales: int}|null,
     * }
     *
     * @throws TenantNotSet
     */
    public function figures(Period $period, ?array $outlets): array
    {
        $start = $period->start();
        $previous = $period->previous();
        $trend = $period->trend();

        return [
            'series' => $this->points($trend, $start, $period->end, $outlets, false),
            'previous' => $previous === null ? null : $this->points($trend, $previous[0], $previous[1], $outlets, true),
            'now' => $this->split->totals($start, $period->end, $outlets),
            'before' => $previous === null ? null : $this->split->totals($previous[0], $previous[1], $outlets),
        ];
    }

    /**
     * Each point's orders and sales (HITL 54: by the day, the week or the month), its days added up; none at zero.
     *
     * @param  list<string>|null  $outlets
     * @return list<array{orders: int, memberOrders: int, sales: int, memberSales: int}>
     *
     * @throws TenantNotSet
     */
    private function points(TrendPoints $trend, CarbonImmutable $from, CarbonImmutable $to, ?array $outlets, bool $previous): array
    {
        return $trend->fold($this->split->daily($from, $to, $outlets), self::NONE, fn (array $sum, array $day): array => [
            'orders' => $sum['orders'] + $day['orders'],
            'memberOrders' => $sum['memberOrders'] + $day['memberOrders'],
            'sales' => $sum['sales'] + $day['sales'],
            'memberSales' => $sum['memberSales'] + $day['memberSales'],
        ], $previous);
    }

    /**
     * @param  list<string>|null  $outlets
     * @return array<string, array{orders: int, memberOrders: int, sales: int, memberSales: int}>
     *
     * @throws TenantNotSet
     */
    private function parts(string $part, CarbonImmutable $from, CarbonImmutable $to, ?array $outlets): array
    {
        return $part === 'tier' ? $this->tiers($from, $to, $outlets) : $this->split->by($part, $from, $to, $outlets);
    }

    /**
     * The Members' orders and Gross Sales by their tier on the as-of date; a Member with no tier reads `''`.
     *
     * @param  list<string>|null  $outlets
     * @return array<string, array{orders: int, memberOrders: int, sales: int, memberSales: int}>
     *
     * @throws TenantNotSet
     */
    private function tiers(CarbonImmutable $from, CarbonImmutable $to, ?array $outlets): array
    {
        $tiers = $this->facts->profiles()->select(['member_id', 'tier']);

        return $this->facts->daily()
            ->joinSub($tiers, 'profiles', 'profiles.member_id', '=', MemberFacts::DAILY.'.member_id')
            ->whereBetween('business_date', [$from->toDateString(), $to->toDateString()])
            ->when($outlets !== null, fn (Builder $query) => $query->whereIn('outlet_id', $outlets))
            ->groupBy('profiles.tier')
            ->selectRaw("coalesce(profiles.tier, '') as part, coalesce(sum(visits), 0) as orders, coalesce(sum(gross_sales), 0) as sales")
            ->get()
            ->mapWithKeys(fn (object $row): array => [(string) $row->part => [
                'orders' => (int) $row->orders,
                'memberOrders' => (int) $row->orders,
                'sales' => (int) $row->sales,
                'memberSales' => (int) $row->sales,
            ]])
            ->all();
    }

    /**
     * A row for every part with orders in either period.
     *
     * @param  array<string, array{orders: int, memberOrders: int, sales: int, memberSales: int}>  $now
     * @param  array<string, array{orders: int, memberOrders: int, sales: int, memberSales: int}>|null  $before
     * @return list<array{key: string, now: array{orders: int, memberOrders: int, sales: int, memberSales: int}, before: array{orders: int, memberOrders: int, sales: int, memberSales: int}|null}>
     */
    private static function rows(array $now, ?array $before): array
    {
        $keys = array_values(array_unique([...array_keys($now), ...array_keys($before ?? [])]));

        return array_map(fn (int|string $key): array => [
            'key' => (string) $key,
            'now' => $now[$key] ?? self::NONE,
            'before' => $before === null ? null : ($before[$key] ?? self::NONE),
        ], $keys);
    }

    private const NONE = ['orders' => 0, 'memberOrders' => 0, 'sales' => 0, 'memberSales' => 0];
}
