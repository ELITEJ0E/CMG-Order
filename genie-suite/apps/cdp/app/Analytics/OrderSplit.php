<?php

namespace App\Analytics;

use App\Tenancy\TenantNotSet;
use App\Warehouse\LifecycleHistory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;

/**
 * How the current Tenant's orders split between Members and guests (CDP hi-fi Member Trends' Acquisition Funnel,
 * Member Contribution): the POS Orders not voided and their Gross Sales (ADR-039), all of them and the Members' own,
 * over any dates, a day at a time, or by outlet, order channel or order type. A guest order is one with no Member on
 * it. Totals only, never a Member.
 */
final readonly class OrderSplit
{
    /** What a split can group by, and its column in the warehouse. */
    public const PARTS = ['outlet' => 'outlet_id', 'channel' => 'channel', 'orderType' => 'order_type'];

    public function __construct(private LifecycleHistory $history) {}

    /**
     * The orders and Gross Sales in the dates.
     *
     * @param  list<string>|null  $outlets  only these outlets' orders; null for every outlet
     * @return array{orders: int, memberOrders: int, sales: int, memberSales: int}
     *
     * @throws TenantNotSet
     */
    public function totals(CarbonImmutable $from, CarbonImmutable $to, ?array $outlets = null): array
    {
        return self::row($this->within($from, $to, $outlets)->selectRaw(self::SUMS)->first());
    }

    /**
     * Each day's orders and Gross Sales, by date; a day with none is left out.
     *
     * @param  list<string>|null  $outlets
     * @return array<string, array{orders: int, memberOrders: int, sales: int, memberSales: int}>
     *
     * @throws TenantNotSet
     */
    public function daily(CarbonImmutable $from, CarbonImmutable $to, ?array $outlets = null): array
    {
        return $this->within($from, $to, $outlets)
            ->groupBy('business_date')
            ->selectRaw('business_date::text as part, '.self::SUMS)
            ->get()
            ->mapWithKeys(fn (object $row): array => [$row->part => self::row($row)])
            ->all();
    }

    /**
     * The orders and Gross Sales in the dates by outlet, order channel or order type; a part with no order is left out.
     * An order the POS sent without one reads `''`.
     *
     * @param  key-of<self::PARTS>  $part
     * @param  list<string>|null  $outlets
     * @return array<string, array{orders: int, memberOrders: int, sales: int, memberSales: int}>
     *
     * @throws TenantNotSet
     */
    public function by(string $part, CarbonImmutable $from, CarbonImmutable $to, ?array $outlets = null): array
    {
        $column = self::PARTS[$part];

        return $this->within($from, $to, $outlets)
            ->groupBy($column)
            ->selectRaw("coalesce({$column}, '') as part, ".self::SUMS)
            ->get()
            ->mapWithKeys(fn (object $row): array => [(string) $row->part => self::row($row)])
            ->all();
    }

    private const SUMS = 'coalesce(sum(orders), 0) as orders, coalesce(sum(member_orders), 0) as member_orders, '
        .'coalesce(sum(gross_sales), 0) as sales, coalesce(sum(member_gross_sales), 0) as member_sales';

    /**
     * @param  list<string>|null  $outlets
     *
     * @throws TenantNotSet
     */
    private function within(CarbonImmutable $from, CarbonImmutable $to, ?array $outlets): Builder
    {
        return $this->history->orders()
            ->whereBetween('business_date', [$from->toDateString(), $to->toDateString()])
            ->when($outlets !== null, fn (Builder $query) => $query->whereIn('outlet_id', $outlets));
    }

    /**
     * @return array{orders: int, memberOrders: int, sales: int, memberSales: int}
     */
    private static function row(?object $row): array
    {
        return [
            'orders' => (int) ($row->orders ?? 0),
            'memberOrders' => (int) ($row->member_orders ?? 0),
            'sales' => (int) ($row->sales ?? 0),
            'memberSales' => (int) ($row->member_sales ?? 0),
        ];
    }
}
