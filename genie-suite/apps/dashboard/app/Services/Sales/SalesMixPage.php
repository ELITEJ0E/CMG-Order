<?php

namespace App\Services\Sales;

use App\Data\Sales\MixSegmentRowData;
use App\Data\Sales\MixSharePointData;
use App\Data\Sales\MixSpreadRowData;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\Mart\Mart;
use App\Services\Dashboard\Mart\MartQuery;
use App\Services\Outlets\OutletDirectory;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * A mix's own page (hi-fi v0.1 `channels`, `order-types`, `dayparts`,
 * `payment-methods`): each segment's figures, its share of net sales through
 * the period, and how each outlet's and region's net sales split across the
 * segments. One query per period by segment and outlet carries the figures
 * and both spreads; the shares over time, the busiest daypart or top order
 * type, and a channel's recipe cost come from one query each.
 */
class SalesMixPage
{
    /** Up to this many days the shares go day by day; past it, week by week. */
    private const DAILY_UP_TO = 31;

    public function __construct(
        private readonly MartQuery $martQuery,
        private readonly OutletDirectory $outletDirectory,
    ) {}

    /**
     * @return array{segments: list<MixSegmentRowData>, byOutlet: list<MixSpreadRowData>, byRegion: list<MixSpreadRowData>}
     */
    public function for(DashboardFilters $filters, SalesMixLens $lens): array
    {
        // Once per request for the same arguments, so cards sharing it read it once
        // (bound scoped; card-registry.md, Loading it).
        return once(fn (): array => $this->load($filters, $lens));
    }

    private function load(DashboardFilters $filters, SalesMixLens $lens): array
    {
        $comparison = $filters->comparison();
        $current = $this->byOutletRows($filters, $lens);
        $previous = $comparison === null ? null : $this->byOutletRows($comparison, $lens);

        $outlets = $this->outletDirectory->for($filters, $current->pluck('outlet_id')->map(fn ($id) => (string) $id)->unique()->values()->all());
        $segments = self::sumBy($current, fn (object $row) => (string) $row->mix_key);
        $previousSegments = $previous === null ? null : self::sumBy($previous, fn (object $row) => (string) $row->mix_key);

        return [
            'segments' => $this->segments($filters, $lens, $segments, $previousSegments),
            'byOutlet' => self::spread($current, fn (object $row) => [
                (string) $row->outlet_id,
                $outlets[(string) $row->outlet_id]['name'] ?? (string) $row->outlet_id,
            ]),
            'byRegion' => self::spread($current, function (object $row) use ($outlets) {
                $region = $outlets[(string) $row->outlet_id]['region'] ?? OutletDirectory::UNASSIGNED_REGION;

                return [$region, $region];
            }),
        ];
    }

    /**
     * @param  array<string, array{name: string, netSales: float, orders: float, grossSales: float}>  $segments
     * @param  array<string, array{name: string, netSales: float, orders: float, grossSales: float}>|null  $previous
     * @return list<MixSegmentRowData>
     */
    private function segments(DashboardFilters $filters, SalesMixLens $lens, array $segments, ?array $previous): array
    {
        $total = array_sum(array_column($segments, 'netSales'));
        $previousTotal = $previous === null ? null : array_sum(array_column($previous, 'netSales'));
        $costs = $lens === SalesMixLens::Channel ? $this->recipeCostByChannel($filters) : null;
        $tops = $lens->topBy() === null ? [] : $this->tops($filters, $lens, $lens->topBy());
        $points = $this->sharePoints($filters, $lens);

        $rows = [];

        foreach ($segments as $key => $segment) {
            $key = (string) $key;
            $net = $segment['netSales'];
            $before = $previous[$key]['netSales'] ?? null;
            $grossProfit = $costs === null ? null : $segment['grossSales'] - ($costs[$key] ?? 0.0);

            $rows[] = new MixSegmentRowData(
                key: $key,
                name: $lens->label($key, $segment['name']),
                netSales: $net,
                previousNetSales: $before,
                changePct: $before !== null && $before > 0 ? (($net - $before) / $before) * 100 : null,
                sharePct: $total > 0 ? ($net / $total) * 100 : 0.0,
                previousSharePct: $previousTotal === null
                    ? null
                    : ($previousTotal > 0 ? (($before ?? 0.0) / $previousTotal) * 100 : null),
                orders: (int) $segment['orders'],
                aov: $segment['orders'] > 0 ? $net / $segment['orders'] : null,
                grossProfit: $grossProfit,
                grossMarginPct: $grossProfit !== null && $segment['grossSales'] > 0 ? ($grossProfit / $segment['grossSales']) * 100 : null,
                top: $tops[$key] ?? null,
                sharePoints: $points[$key] ?? [],
            );
        }

        $order = $lens->fixedOrder();

        usort($rows, $order === null
            ? fn (MixSegmentRowData $a, MixSegmentRowData $b) => [$b->netSales, $a->name] <=> [$a->netSales, $b->name]
            : fn (MixSegmentRowData $a, MixSegmentRowData $b) => array_search($a->key, $order, true) <=> array_search($b->key, $order, true));

        return $rows;
    }

    /**
     * Net sales, orders and gross sales by segment and outlet.
     *
     * @return Collection<int, object>
     */
    private function byOutletRows(DashboardFilters $filters, SalesMixLens $lens): Collection
    {
        $key = $lens->keyExpression();
        $label = $lens->labelExpression() ?? 'NULL';

        return $this->martQuery->builder($lens->mart(), $filters)
            ->selectRaw("{$key} as mix_key, {$label} as mix_label, outlet_id")
            ->selectRaw('COALESCE(SUM(net_sales), 0) as net_sales, COALESCE(SUM(total_orders), 0) as orders, COALESCE(SUM(gross_sales), 0) as gross_sales')
            ->groupByRaw("{$key}, outlet_id")
            ->toBase()
            ->get();
    }

    /**
     * Recipe cost by channel, from the menu mart, for gross profit as on the
     * Gross Profit card: gross sales less recipe cost.
     *
     * @return array<string, float>
     */
    private function recipeCostByChannel(DashboardFilters $filters): array
    {
        return $this->martQuery->builder(Mart::DailyMenu, $filters)
            ->selectRaw('channel, COALESCE(SUM(ideal_food_cost), 0) as cost')
            ->groupBy('channel')
            ->toBase()
            ->get()
            ->mapWithKeys(fn (object $row) => [(string) $row->channel => (float) $row->cost])
            ->all();
    }

    /**
     * Each segment's largest part by another lens, by net sales, from the
     * hourly mart (it has the hour, the channel and the order type).
     *
     * @return array<string, string>
     */
    private function tops(DashboardFilters $filters, SalesMixLens $lens, SalesMixLens $by): array
    {
        $key = $lens->keyExpression();
        $byKey = $by->keyExpression();
        $byLabel = $by->labelExpression() ?? 'NULL';

        $best = [];

        $this->martQuery->builder(Mart::HourlySales, $filters)
            ->selectRaw("{$key} as mix_key, {$byKey} as top_key, {$byLabel} as top_label, COALESCE(SUM(net_sales), 0) as net_sales")
            ->groupByRaw("{$key}, {$byKey}")
            ->toBase()
            ->get()
            ->each(function (object $row) use (&$best, $by) {
                $key = (string) $row->mix_key;
                $net = (float) $row->net_sales;

                if (! isset($best[$key]) || $net > $best[$key]['net']) {
                    $best[$key] = [
                        'net' => $net,
                        'label' => $by->label((string) $row->top_key, $row->top_label === null ? null : (string) $row->top_label),
                    ];
                }
            });

        return array_map(fn (array $top) => $top['label'], $best);
    }

    /**
     * Each segment's share of net sales day by day, or week by week from the
     * period's first day when the period runs past a month. A stretch with no
     * sales at all is left out; a segment with none in a stretch has 0%.
     *
     * @return array<string, list<MixSharePointData>>
     */
    private function sharePoints(DashboardFilters $filters, SalesMixLens $lens): array
    {
        $range = $filters->dateRange();

        if ($range === null) {
            return [];
        }

        $start = $range['start']->copy()->startOfDay();
        $end = $range['end']->copy()->startOfDay();
        $size = (int) $start->diffInDays($end) + 1 > self::DAILY_UP_TO ? 7 : 1;
        $key = $lens->keyExpression();
        $bucket = "((business_date - DATE '{$start->toDateString()}') / {$size})";

        $sums = [];

        $this->martQuery->builder($lens->mart(), $filters)
            ->selectRaw("{$key} as mix_key, {$bucket} as bucket, COALESCE(SUM(net_sales), 0) as net_sales")
            ->groupByRaw("{$key}, {$bucket}")
            ->toBase()
            ->get()
            ->each(function (object $row) use (&$sums) {
                $sums[(int) $row->bucket][(string) $row->mix_key] = (float) $row->net_sales;
            });

        ksort($sums);
        $keys = array_unique(array_merge(...array_map('array_keys', array_values($sums ?: [[]]))));
        $points = [];

        foreach ($sums as $index => $bySegment) {
            $total = array_sum($bySegment);

            if ($total <= 0) {
                continue;
            }

            $from = $start->copy()->addDays($index * $size);
            $to = Carbon::parse(min($from->copy()->addDays($size - 1)->toDateString(), $end->toDateString()));

            foreach ($keys as $segment) {
                $points[(string) $segment][] = new MixSharePointData(
                    start: $from->toDateString(),
                    end: $to->toDateString(),
                    sharePct: (($bySegment[$segment] ?? 0.0) / $total) * 100,
                );
            }
        }

        return $points;
    }

    /**
     * @param  Collection<int, object>  $rows
     * @param  callable(object): string  $keyOf
     * @return array<string, array{name: string, netSales: float, orders: float, grossSales: float}>
     */
    private static function sumBy(Collection $rows, callable $keyOf): array
    {
        $sums = [];

        foreach ($rows as $row) {
            $key = $keyOf($row);
            $sums[$key] ??= ['name' => (string) ($row->mix_label ?? ''), 'netSales' => 0.0, 'orders' => 0.0, 'grossSales' => 0.0];
            $sums[$key]['netSales'] += (float) $row->net_sales;
            $sums[$key]['orders'] += (float) $row->orders;
            $sums[$key]['grossSales'] += (float) $row->gross_sales;
        }

        return $sums;
    }

    /**
     * Rows of the "by Outlet" table, largest first: each row's net sales and
     * each segment's share of them.
     *
     * @param  Collection<int, object>  $rows
     * @param  callable(object): array{0: string, 1: string}  $keyOf  the row's key and name
     * @return list<MixSpreadRowData>
     */
    private static function spread(Collection $rows, callable $keyOf): array
    {
        $groups = [];

        foreach ($rows as $row) {
            [$key, $name] = $keyOf($row);
            $groups[$key] ??= ['name' => $name, 'segments' => []];
            $segment = (string) $row->mix_key;
            $groups[$key]['segments'][$segment] = ($groups[$key]['segments'][$segment] ?? 0.0) + (float) $row->net_sales;
        }

        $spread = [];

        foreach ($groups as $key => $group) {
            $total = array_sum($group['segments']);
            $spread[] = new MixSpreadRowData(
                key: (string) $key,
                name: $group['name'],
                netSales: $total,
                shares: array_map(fn (float $net) => $total > 0 ? ($net / $total) * 100 : 0.0, $group['segments']),
            );
        }

        usort($spread, fn (MixSpreadRowData $a, MixSpreadRowData $b) => [$b->netSales, $a->name] <=> [$a->netSales, $b->name]);

        return $spread;
    }
}
