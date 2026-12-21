<?php

namespace App\Services\Menu;

use App\Data\Menu\TopItemsOutletRowData;
use App\Data\Shared\MetricData;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\Mart\Mart;
use App\Services\Dashboard\Mart\MartFamily;
use App\Services\Dashboard\Mart\MartQuery;
use App\Services\Dashboard\TrendSeries;
use Illuminate\Database\Eloquent\Builder;

/**
 * Top 10 Items' Share (hi-fi v0.1 `top-10-items-share`, HITL 17 c): the ten
 * items with the most units over the period, and their share of the menu's
 * units. High means a few items carry the menu.
 *
 * The ten are worked out once for the whole period, from MenuLedger, and
 * followed through it point by point and into the comparison period (HITL 25 a):
 * the change says how this period's best sellers did before. Menu items only,
 * merchandise left out, as on the other Menu measures; add-ons count, since
 * the mart has no class for them (HITL 25 c).
 */
final class TopItemsShare
{
    public const COUNT = 10;

    public function __construct(
        private readonly MartQuery $martQuery,
        private readonly TrendSeries $trendSeries,
    ) {}

    public function metric(DashboardFilters $filters, MenuLedger $ledger): MetricData
    {
        // Once per request for the same arguments, so cards sharing it read it once
        // (bound scoped; card-registry.md, Loading it).
        return once(fn (): MetricData => $this->loadMetric($filters, $ledger));
    }

    private function loadMetric(DashboardFilters $filters, MenuLedger $ledger): MetricData
    {
        $codes = $ledger->topCodes(self::COUNT);
        $points = $this->trendSeries->points($filters, Mart::DailyMenu);
        $units = 'COALESCE(SUM(quantity), 0)';
        $all = $this->trendSeries->sums($points, Mart::DailyMenu, $filters, ['units' => $units], fn (Builder $query) => MenuLedgerQuery::menuItemsOnly($query));
        $top = $this->trendSeries->sums($points, Mart::DailyMenu, $filters, ['units' => $units], fn (Builder $query) => $codes === []
            ? $query->whereRaw('1 = 0')
            : MenuLedgerQuery::menuItemsOnly($query)->whereIn('product_id', $codes));

        $share = fn (float $top, float $units) => $units > 0 ? $top / $units * 100 : null;
        $total = fn (array $top, array $all) => $share(array_sum($top), array_sum($all));
        $byPoint = fn (array $top, array $all) => TrendSeries::combine([$top, $all], fn (float $top, float $units) => $share($top, $units) ?? 0.0);
        $previous = $all['previous'] === null ? null : [$top['previous']['units'] ?? [], $all['previous']['units']];

        return $points->metric(
            $total($top['current']['units'], $all['current']['units']),
            $previous === null ? null : $total(...$previous),
            $byPoint($top['current']['units'], $all['current']['units']),
            $previous === null ? null : $byPoint(...$previous),
        );
    }

    /**
     * Each outlet's share of its units from the period's top items, highest
     * first, against its share from the same items in the comparison period.
     *
     * @return list<TopItemsOutletRowData>
     */
    public function outlets(DashboardFilters $filters, MenuLedger $ledger): array
    {
        $comparison = $filters->comparison();
        $codes = $ledger->topCodes(self::COUNT);
        $current = $this->byOutlet($filters, $codes);
        $previous = $comparison === null ? [] : $this->byOutlet($comparison, $codes);

        $rows = [];

        foreach ($current as $key => $outlet) {
            if ($outlet['units'] <= 0) {
                continue;
            }

            $before = $previous[$key] ?? null;

            $rows[] = new TopItemsOutletRowData(
                key: (string) $key,
                name: $outlet['name'],
                topUnits: (int) $outlet['top'],
                sharePct: $outlet['top'] / $outlet['units'] * 100,
                previousSharePct: $before !== null && $before['units'] > 0 ? $before['top'] / $before['units'] * 100 : null,
            );
        }

        usort($rows, fn (TopItemsOutletRowData $a, TopItemsOutletRowData $b) => [$b->sharePct, $a->name] <=> [$a->sharePct, $b->name]);

        return $rows;
    }

    /**
     * The menu's units and the top items' units, outlet by outlet.
     *
     * @param  list<string>  $codes
     * @return array<string, array{name: string, units: float, top: float}>
     */
    private function byOutlet(DashboardFilters $filters, array $codes): array
    {
        return $this->scoped(MartFamily::Menu, $filters, $codes)
            ->selectRaw('outlet_id, MAX(outlet_name) as outlet_name')
            ->groupBy('outlet_id')
            ->toBase()
            ->get()
            ->mapWithKeys(fn (object $row) => [(string) $row->outlet_id => [
                'name' => filled($row->outlet_name) ? (string) $row->outlet_name : (string) $row->outlet_id,
                'units' => (float) $row->units,
                'top' => (float) $row->top_units,
            ]])
            ->all();
    }

    /**
     * Menu rows under the filters, selecting their units and the top items' units.
     *
     * @param  list<string>  $codes
     */
    private function scoped(Mart|MartFamily $mart, DashboardFilters $filters, array $codes): Builder
    {
        $query = MenuLedgerQuery::menuItemsOnly($this->martQuery->builder($mart, $filters))
            ->selectRaw('COALESCE(SUM(quantity), 0) as units');

        if ($codes === []) {
            return $query->selectRaw('0 as top_units');
        }

        $placeholders = implode(', ', array_fill(0, count($codes), '?'));

        return $query->selectRaw(
            "COALESCE(SUM(CASE WHEN product_id IN ({$placeholders}) THEN quantity ELSE 0 END), 0) as top_units",
            $codes,
        );
    }
}
