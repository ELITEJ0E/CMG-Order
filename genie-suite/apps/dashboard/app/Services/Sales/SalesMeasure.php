<?php

namespace App\Services\Sales;

use App\Services\Breakdown\BreakdownDimension;

/**
 * The trading measures with a page of their own (hi-fi v0.1 `net-sales`,
 * `gross-profit`, `orders`, `aov`), by their address under /sales.
 */
enum SalesMeasure: string
{
    case NetSales = 'net-sales';
    case GrossProfit = 'gross-profit';
    case Orders = 'orders';
    case Aov = 'aov';

    /** The measure's id in `SalesKpis` and the frontend's measure registry. */
    public function metricId(): string
    {
        return match ($this) {
            self::NetSales => 'netSales',
            self::GrossProfit => 'grossProfit',
            self::Orders => 'orders',
            self::Aov => 'aov',
        };
    }

    /**
     * The breakdown's segments, in order. An order spans categories, so only
     * the measures of item sales split by category.
     *
     * @return list<BreakdownDimension>
     */
    public function dimensions(): array
    {
        return match ($this) {
            self::NetSales => [BreakdownDimension::Outlet, BreakdownDimension::Channel, BreakdownDimension::OrderType, BreakdownDimension::Category],
            self::GrossProfit => [BreakdownDimension::Outlet, BreakdownDimension::Category],
            self::Orders, self::Aov => [BreakdownDimension::Outlet, BreakdownDimension::Channel, BreakdownDimension::OrderType],
        };
    }

    /**
     * The measures its trend can be set beside, in the order of the Compare
     * with boxes (hi-fi v1.2 `.m1-compare`): ids in `SalesKpis`.
     *
     * @return list<string>
     */
    public function compareWith(): array
    {
        return match ($this) {
            self::NetSales => ['orders', 'aov', 'grossProfit'],
            default => [],
        };
    }

    /** True when the rows add up to the page's figure, so each has a share. */
    public function additive(): bool
    {
        return $this === self::NetSales || $this === self::Orders;
    }
}
