<?php

namespace App\Analytics;

use App\Tenancy\TenantNotSet;
use App\Warehouse\MemberFacts;
use App\Warehouse\OrderHabits;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;

/**
 * Ordering Habits (CDP hi-fi v1.0 `habits.html`, `basket-model.js`; HITL 3 group A, A4): when and what Members order,
 * and who orders only on a discount. Members' orders only, totals only, never a Member.
 *
 * Member Orders, When Members Order, Frequently Bought Together and Discount Reliance follow the Outlets filter. Orders
 * per Member, the Repeat Rate and the Median Visit Cadence are brand-wide (the prototype's `PANEL`): a Member who
 * ordered at any outlet. Each draws the period's points (`TrendPoints`, HITL 54): a point's figure is over its own
 * days, as the headline is over the period's.
 *
 * The Visit Cadence is the gap in days between a day a Member visited and the one before, as their Rhythm counts it
 * (two orders on one day are one visit day); the gap may reach back before the dates.
 */
final readonly class OrderingHabits
{
    /** A pair counts only when it is in at least this many orders, so a pair seen once or twice cannot top a list. */
    public const MIN_TOGETHER = 8;

    /** Top Pairs: bought together at least this many times more than chance. */
    public const MIN_LIFT = 1.5;

    /** The rows each of Frequently Bought Together's lists shows. */
    public const SHOWN = 5;

    /** The quietest two hours are looked for from 8am to 10pm, Monday to Thursday (`habits.html` `heatOf`). */
    private const QUIET_FROM = 8;

    private const QUIET_LAST = 20;

    /** The trading day starts at 7am, as the heatmap's row and the CDP's Day Parts: earlier hours close the day before. */
    private const DAY_START = 7;

    public function __construct(
        private OrderSplit $split,
        private MemberFacts $facts,
        private OrderHabits $habits,
    ) {}

    /**
     * The page's reading.
     *
     * @param  list<string>|null  $outlets  only these outlets' orders, where the figure follows the filter; null for every outlet
     * @return array<string, mixed>
     *
     * @throws TenantNotSet
     */
    public function read(Period $period, ?array $outlets): array
    {
        $now = [$period->start(), $period->end];
        $previous = $period->previous();
        $trend = $period->trend();
        $ranges = $this->ranges($period);
        $members = $this->members($ranges['all']);
        $cadence = $this->cadence($ranges['all']);
        $memberOrders = fn (CarbonImmutable $from, CarbonImmutable $to, bool $before): array => $trend->fold(
            $this->split->daily($from, $to, $outlets), 0, fn (int $sum, array $day): int => $sum + $day['memberOrders'], $before,
        );

        return [
            'memberOrders' => [
                'now' => $this->split->totals(...$now, outlets: $outlets)['memberOrders'],
                'before' => $previous === null ? null : $this->split->totals(...$previous, outlets: $outlets)['memberOrders'],
                'series' => $memberOrders(...$now, before: false),
                'previous' => $previous === null ? null : $memberOrders(...$previous, before: true),
            ],
            'members' => self::split($ranges, $members, self::NO_MEMBERS),
            'cadence' => self::split($ranges, array_map(fn (?array $gaps): ?float => $gaps['median'] ?? null, $cadence), null),
            'heat' => $this->heat($now, $outlets),
            'together' => $this->together($now, $outlets),
            'reliance' => $this->reliance($now, $outlets),
        ];
    }

    /**
     * A brand-wide figure page's reading: each line by point, the figure against the period before, then by tier and
     * preferred order channel, each part with its weight (the Members it is over, or the gaps a median is read from).
     *
     * @return array{series: array<string, list<int|float|null>>, previous: list<int|float|null>|null, now: int|float|null, before: int|float|null, breakdown: array<string, list<array{key: string, now: int|float|null, before: int|float|null, weight: int}>>}
     *
     * @throws TenantNotSet
     */
    public function measure(HabitsMeasure $measure, Period $period): array
    {
        $ranges = $this->ranges($period);
        [$figure] = $measure->lines();
        $cadence = $measure === HabitsMeasure::VisitCadence;
        $values = $cadence ? $this->cadence($ranges['all']) : $this->members($ranges['all']);
        $value = fn (string $name, ?array $read): int|float|null => self::line($name, $read);
        $at = fn (int $index, string $name): int|float|null => $value($name, $values[$index] ?? null);
        $points = fn (array $indexes, string $name): array => array_map(fn (?int $index): int|float|null => $index === null ? null : $at($index, $name), $indexes);
        $hasBefore = $ranges['before'] !== null;

        return [
            'series' => collect($measure->lines())->mapWithKeys(fn (string $name): array => [$name => $points($ranges['points'], $name)])->all(),
            'previous' => $hasBefore ? $points($ranges['previous'], $figure) : null,
            'now' => $at($ranges['now'], $figure),
            'before' => $hasBefore ? $at($ranges['before'], $figure) : null,
            'breakdown' => collect($measure->parts())->mapWithKeys(function (string $part) use ($ranges, $cadence, $figure, $value, $hasBefore): array {
                $dates = $hasBefore ? [$ranges['all'][$ranges['now']], $ranges['all'][$ranges['before']]] : [$ranges['all'][$ranges['now']]];
                $byPart = $cadence ? $this->cadence($dates, $part) : $this->members($dates, $part);
                $keys = array_values(array_unique([...array_keys($byPart[0] ?? []), ...array_keys($byPart[1] ?? [])]));

                return [$part => array_map(fn (string $key): array => [
                    'key' => $key,
                    'now' => $value($figure, $byPart[0][$key] ?? null),
                    'before' => $hasBefore ? $value($figure, $byPart[1][$key] ?? null) : null,
                    'weight' => (int) ($cadence ? ($byPart[0][$key]['gaps'] ?? 0) : ($byPart[0][$key]['members'] ?? 0)),
                ], $keys)];
            })->all(),
        ];
    }

    /**
     * Every range read at once: the period, the compare range, and each point of both, with the place of each in `all`
     * (null for a compare point the range has none for).
     *
     * @return array{all: list<array{0: CarbonImmutable, 1: CarbonImmutable}>, now: int, before: int|null, points: list<int>, previous: list<int|null>}
     */
    private function ranges(Period $period): array
    {
        $trend = $period->trend();
        $previous = $period->previous();
        $all = [[$period->start(), $period->end]];
        $before = null;

        if ($previous !== null) {
            $before = count($all);
            $all[] = $previous;
        }

        $pair = fn (CarbonImmutable $from, CarbonImmutable $to): array => [$from, $to];
        $points = $trend->map($pair);
        $first = count($all);
        array_push($all, ...$points);
        $previousPoints = array_map(function (?array $point) use (&$all): ?int {
            if ($point === null) {
                return null;
            }

            $all[] = $point;

            return count($all) - 1;
        }, $previous === null ? [] : $trend->map($pair, previous: true));

        return [
            'all' => $all,
            'now' => 0,
            'before' => $before,
            'points' => range($first, $first + count($points) - 1),
            'previous' => $previousPoints,
        ];
    }

    /**
     * The period's figure, the period before's, and each point's of both, from what was read for every range.
     *
     * @template T
     *
     * @param  array{all: list<array{0: CarbonImmutable, 1: CarbonImmutable}>, now: int, before: int|null, points: list<int>, previous: list<int|null>}  $ranges
     * @param  array<int, T>  $values
     * @param  T  $none
     * @return array{now: T, before: T|null, series: list<T>, previous: list<T|null>|null}
     */
    private static function split(array $ranges, array $values, mixed $none): array
    {
        $of = fn (?int $index): mixed => $index === null ? null : $values[$index] ?? $none;

        return [
            'now' => $of($ranges['now']),
            'before' => $ranges['before'] === null ? null : $of($ranges['before']),
            'series' => array_map($of, $ranges['points']),
            'previous' => $ranges['before'] === null ? null : array_map($of, $ranges['previous']),
        ];
    }

    /**
     * Each range's Member orders, the Members who placed them and those of them with two or more, brand-wide; by the
     * Member's tier or preferred order channel when a part is named (`''` for none), keyed by range then part.
     *
     * @param  list<array{0: CarbonImmutable, 1: CarbonImmutable}>  $ranges
     * @return ($part is null ? array<int, array{orders: int, members: int, repeat: int}> : array<int, array<string, array{orders: int, members: int, repeat: int}>>)
     *
     * @throws TenantNotSet
     */
    private function members(array $ranges, ?string $part = null): array
    {
        $daily = $this->facts->daily();
        $perMember = $daily
            ->joinSub(self::rangeTable($daily, $ranges), 'ranges', self::within(MemberFacts::DAILY))
            ->groupBy('ranges.idx', MemberFacts::DAILY.'.member_id')
            ->selectRaw('ranges.idx, '.MemberFacts::DAILY.'.member_id, sum(visits) as orders');

        return $this->byRange(
            $perMember->newQuery()->fromSub($perMember, 'per_member'),
            'per_member',
            $part,
            'coalesce(sum(orders), 0) as orders, count(*) as members, count(*) filter (where orders >= 2) as repeat',
            fn (object $row): array => ['orders' => (int) $row->orders, 'members' => (int) $row->members, 'repeat' => (int) $row->repeat],
        );
    }

    /**
     * Each range's median gap in days between an order in it and the Member's order before (0 on the same day, as the
     * prototype counts it, the user 2026-11-25), and the gaps it is read from; a range with none is left out. By part
     * as `members`.
     *
     * @param  list<array{0: CarbonImmutable, 1: CarbonImmutable}>  $ranges
     * @return ($part is null ? array<int, array{median: float, gaps: int}> : array<int, array<string, array{median: float, gaps: int}>>)
     *
     * @throws TenantNotSet
     */
    private function cadence(array $ranges, ?string $part = null): array
    {
        $orders = $this->habits->orderGaps();
        $gaps = $orders
            ->joinSub(self::rangeTable($orders, $ranges), 'ranges', self::within(OrderHabits::ORDER_GAPS))
            ->whereNotNull('gap_days')
            ->select(['ranges.idx', OrderHabits::ORDER_GAPS.'.member_id', 'gap_days']);

        return $this->byRange(
            $gaps->newQuery()->fromSub($gaps, 'gaps'),
            'gaps',
            $part,
            'percentile_cont(0.5) within group (order by gap_days) as median, count(*) as gaps',
            fn (object $row): array => ['median' => round((float) $row->median, 1), 'gaps' => (int) $row->gaps],
        );
    }

    /**
     * Groups rows with a range `idx` and a `member_id` by range, and by the Member's profile part when one is named.
     *
     * @param  callable(object): array<string, int|float>  $map
     * @return array<int, mixed>
     *
     * @throws TenantNotSet
     */
    private function byRange(Builder $query, string $alias, ?string $part, string $select, callable $map): array
    {
        if ($part === null) {
            return $query->groupBy('idx')->selectRaw("idx, {$select}")->get()
                ->mapWithKeys(fn (object $row): array => [(int) $row->idx => $map($row)])->all();
        }

        $column = self::PROFILE_PARTS[$part];

        return $query
            ->joinSub($this->facts->profiles()->select(['member_id', $column]), 'profiles', 'profiles.member_id', '=', "{$alias}.member_id")
            ->groupBy('idx', "profiles.{$column}")
            ->selectRaw("idx, coalesce(profiles.{$column}, '') as part, {$select}")
            ->orderBy('idx')->orderBy('part')
            ->get()
            ->groupBy(fn (object $row): int => (int) $row->idx)
            ->map(fn (Collection $rows): array => $rows->mapWithKeys(fn (object $row): array => [(string) $row->part => $map($row)])->all())
            ->all();
    }

    /** The profile column each brand-wide breakdown's part is. */
    private const PROFILE_PARTS = ['tier' => 'tier', 'channel' => 'main_channel'];

    /**
     * A line's value from a range's Members or gaps; a ratio or a median with nothing to read is null.
     *
     * @param  array<string, int|float>|null  $value
     */
    private static function line(string $line, ?array $value): int|float|null
    {
        $members = (int) ($value['members'] ?? 0);

        return match ($line) {
            'ordersPerMember' => $members === 0 ? null : $value['orders'] / $members,
            'repeatRate' => $members === 0 ? null : $value['repeat'] / $members,
            'memberOrders' => (int) ($value['orders'] ?? 0),
            'uniqueMembers' => $members,
            'repeatMembers' => (int) ($value['repeat'] ?? 0),
            'cadence' => $value['median'] ?? null,
        };
    }

    /**
     * Members' orders by weekday (1 Monday to 7 Sunday, the business date's) and hour of completion, the hours with
     * none left out; the busiest of them; and the quietest two hours in a row while open, Monday to Thursday from 8am
     * to 10pm.
     *
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}  $dates
     * @param  list<string>|null  $outlets
     * @return array{cells: list<array{weekday: int, hour: int, orders: int}>, busiest: array{weekday: int, hour: int}|null, quietest: int|null}
     *
     * @throws TenantNotSet
     */
    private function heat(array $dates, ?array $outlets): array
    {
        $cells = $this->habits->hourly()
            ->whereBetween('business_date', [$dates[0]->toDateString(), $dates[1]->toDateString()])
            ->when($outlets !== null, fn (Builder $query) => $query->whereIn('outlet_id', $outlets))
            ->groupByRaw('extract(isodow from business_date), hour')
            ->selectRaw('extract(isodow from business_date)::integer as weekday, hour, sum(member_orders) as orders')
            ->orderByRaw('1, 2')
            ->get()
            ->map(fn (object $row): array => ['weekday' => (int) $row->weekday, 'hour' => (int) $row->hour, 'orders' => (int) $row->orders])
            ->filter(fn (array $cell): bool => $cell['orders'] > 0)
            ->values();

        if ($cells->isEmpty()) {
            return ['cells' => [], 'busiest' => null, 'quietest' => null];
        }

        // The first of the highest, Monday first and midnight first, as the prototype's scan finds it.
        $busiest = $cells->reduce(fn (?array $top, array $cell): array => $top === null || $cell['orders'] > $top['orders'] ? $cell : $top);
        $monToThu = array_fill(0, 24, 0);

        foreach ($cells->where('weekday', '<=', 4) as $cell) {
            $monToThu[$cell['hour']] += $cell['orders'];
        }

        // While open: both hours within those drawn, from the first with an order to the last (one after midnight
        // closes the day late), so an hour before opening is never the quietest.
        $daytime = $cells->pluck('hour')->filter(fn (int $hour): bool => $hour >= self::DAY_START);
        $closes = $cells->contains(fn (array $cell): bool => $cell['hour'] < self::DAY_START) ? 23 : $daytime->max();
        $from = max(self::QUIET_FROM, $daytime->min() ?? 24);
        $to = min(self::QUIET_LAST, ($closes ?? 0) - 1);
        $quietest = $daytime->isEmpty() || $from > $to ? null : collect(range($from, $to))
            ->reduce(fn (?int $best, int $hour): int => $best === null || $monToThu[$hour] + $monToThu[$hour + 1] < $monToThu[$best] + $monToThu[$best + 1] ? $hour : $best);

        return [
            'cells' => $cells->all(),
            'busiest' => ['weekday' => $busiest['weekday'], 'hour' => $busiest['hour']],
            'quietest' => $quietest,
        ];
    }

    /**
     * Frequently Bought Together (`basket-model.js`), over the Members' orders in the dates: the orders, each item's
     * orders, the pairs bought together more than chance (Top Pairs), and each item's add-ons (By Item). A pair names
     * first the item with more orders; two items of one combo were sold as a set and never make a pair.
     *
     *   together  the orders with both
     *   attach    of the first item's orders, the share that had the second
     *   lift      how many times more often they come together than if bought independently
     *
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}  $dates
     * @param  list<string>|null  $outlets
     * @return array{orders: int, items: list<array{item: string, orders: int}>, pairs: list<array{first: string, second: string, together: int, attach: float, lift: float}>, addOns: object}
     *
     * @throws TenantNotSet
     */
    private function together(array $dates, ?array $outlets): array
    {
        $lines = fn (): Builder => $this->habits->items()
            ->whereBetween('business_date', [$dates[0]->toDateString(), $dates[1]->toDateString()])
            ->when($outlets !== null, fn (Builder $query) => $query->whereIn('outlet_id', $outlets))
            ->select(['pos_order_id', 'item_id', 'combo_id']);

        $query = fn (): Builder => $this->habits->items()->newQuery();
        $orders = (int) $query()->fromSub($lines(), 'lines')->selectRaw('count(distinct pos_order_id) as orders')->value('orders');
        $items = $query()->fromSub($lines(), 'lines')
            ->groupBy('item_id')
            ->selectRaw('item_id, count(distinct pos_order_id) as orders')
            ->get()
            ->mapWithKeys(fn (object $row): array => [(string) $row->item_id => (int) $row->orders]);

        $pairs = $query()->fromSub($lines(), 'a')
            ->joinSub($lines(), 'b', fn (JoinClause $join) => $join->on('a.pos_order_id', '=', 'b.pos_order_id')->on('a.item_id', '<', 'b.item_id'))
            ->whereRaw('(a.combo_id is null or b.combo_id is null or a.combo_id <> b.combo_id)')
            ->groupBy('a.item_id', 'b.item_id')
            ->havingRaw('count(distinct a.pos_order_id) >= ?', [self::MIN_TOGETHER])
            ->selectRaw('a.item_id as a, b.item_id as b, count(distinct a.pos_order_id) as together')
            ->get()
            ->map(function (object $row) use ($items, $orders): array {
                [$first, $second] = $items[$row->a] >= $items[$row->b] ? [(string) $row->a, (string) $row->b] : [(string) $row->b, (string) $row->a];
                $together = (int) $row->together;

                return [
                    'first' => $first,
                    'second' => $second,
                    'together' => $together,
                    'attach' => $together / $items[$first],
                    'back' => $together / $items[$second],
                    'lift' => $together * $orders / ($items[$first] * $items[$second]),
                ];
            });
        $public = fn (array $pair): array => array_diff_key($pair, ['back' => true]);

        return [
            'orders' => $orders,
            'items' => $items->sortKeys()->sortByDesc(fn (int $count): int => $count)
                ->map(fn (int $count, string $item): array => ['item' => $item, 'orders' => $count])->values()->all(),
            'pairs' => $pairs->filter(fn (array $pair): bool => $pair['lift'] >= self::MIN_LIFT)
                ->sort(fn (array $a, array $b): int => [$b['together'], $b['lift'], $a['first'].$a['second']] <=> [$a['together'], $a['lift'], $b['first'].$b['second']])
                ->take(self::SHOWN)->map($public)->values()->all(),
            // An object even when every item ID is a number from 0, which PHP keys as a list.
            'addOns' => (object) $items->keys()->mapWithKeys(fn (string $item): array => [$item => $pairs
                ->filter(fn (array $pair): bool => $pair['first'] === $item || $pair['second'] === $item)
                ->map(fn (array $pair): array => $pair['first'] === $item ? $pair : [
                    ...$pair, 'first' => $pair['second'], 'second' => $pair['first'], 'attach' => $pair['back'], 'back' => $pair['attach'],
                ])
                ->sort(fn (array $a, array $b): int => [$b['attach'], $b['together'], $a['second']] <=> [$a['attach'], $a['together'], $b['second']])
                ->take(self::SHOWN)->map($public)->values()->all()])
                ->filter(fn (array $addOns): bool => $addOns !== [])
                ->all(),
        ];
    }

    /**
     * The Members who ordered in the dates by the share of their orders a Voucher paid for, as a discount or as cash:
     * never, now and then (under 25%), often (25% to 50%) and mostly (over 50%).
     *
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}  $dates
     * @param  list<string>|null  $outlets
     * @return array{never: int, sometimes: int, often: int, mostly: int}
     *
     * @throws TenantNotSet
     */
    private function reliance(array $dates, ?array $outlets): array
    {
        $perMember = $this->facts->daily()
            ->whereBetween('business_date', [$dates[0]->toDateString(), $dates[1]->toDateString()])
            ->when($outlets !== null, fn (Builder $query) => $query->whereIn('outlet_id', $outlets))
            ->groupBy('member_id')
            ->selectRaw('sum(visits) as visits, sum(voucher_visits) as used');

        $row = $perMember->newQuery()->fromSub($perMember, 'per_member')
            ->selectRaw('count(*) filter (where used = 0) as never')
            ->selectRaw('count(*) filter (where used > 0 and used * 4 < visits) as sometimes')
            ->selectRaw('count(*) filter (where used > 0 and used * 4 >= visits and used * 2 <= visits) as often')
            ->selectRaw('count(*) filter (where used * 2 > visits) as mostly')
            ->first();

        return [
            'never' => (int) ($row->never ?? 0),
            'sometimes' => (int) ($row->sometimes ?? 0),
            'often' => (int) ($row->often ?? 0),
            'mostly' => (int) ($row->mostly ?? 0),
        ];
    }

    /**
     * The ranges as a table to join, on the query's own connection: `idx`, `from_on` and `to_on`.
     *
     * @param  list<array{0: CarbonImmutable, 1: CarbonImmutable}>  $ranges
     */
    private static function rangeTable(Builder $on, array $ranges): Builder
    {
        $rows = implode(', ', array_fill(0, count($ranges), '(?::integer, ?::date, ?::date)'));
        $bindings = collect($ranges)->flatMap(fn (array $range, int $index): array => [$index, $range[0]->toDateString(), $range[1]->toDateString()])->all();

        return $on->newQuery()->fromRaw("(values {$rows}) as ranges (idx, from_on, to_on)", $bindings);
    }

    /**
     * A mart's rows on the range's days.
     *
     * @return callable(JoinClause): JoinClause
     */
    private static function within(string $mart): callable
    {
        return fn (JoinClause $join): JoinClause => $join->on("{$mart}.business_date", '>=', 'ranges.from_on')->on("{$mart}.business_date", '<=', 'ranges.to_on');
    }

    private const NO_MEMBERS = ['orders' => 0, 'members' => 0, 'repeat' => 0];
}
