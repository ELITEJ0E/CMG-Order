<?php

namespace App\Data\Outlets;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One outlet's trading for the period: a row of the Outlets table's Sales view
 * and of My Dashboard's Outlet Ranking, which is an instance of that table.
 * Gross profit is gross sales less recipe cost, null when the outlet has no
 * recipe cost; the change is net sales against the comparison period.
 */
#[TypeScript(location: ['Outlets'])]
class OutletSalesRowData extends Data
{
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly ?string $region,
        public readonly int $orders,
        public readonly float $netSales,
        public readonly ?float $grossProfit,
        public readonly ?float $grossMarginPct,
        public readonly ?float $changePct,
    ) {}

    /**
     * @param  array{id: string, name: string, region: string|null, orders: int, net: float, gross: float, recipeFoodCost: float|null, marginPct: float|null, growth: float|null}  $outlet  a row of SalesMetricsQuery::outletPerformance()['outlets']
     */
    public static function fromPerformance(array $outlet): self
    {
        return new self(
            id: $outlet['id'],
            name: (string) $outlet['name'],
            region: $outlet['region'],
            orders: $outlet['orders'],
            netSales: $outlet['net'],
            grossProfit: $outlet['recipeFoodCost'] === null ? null : $outlet['gross'] - $outlet['recipeFoodCost'],
            grossMarginPct: $outlet['marginPct'],
            changePct: $outlet['growth'],
        );
    }
}
