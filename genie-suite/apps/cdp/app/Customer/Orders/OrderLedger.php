<?php

namespace App\Customer\Orders;

use App\Analytics\Period;
use App\Customer\BusinessDay;
use App\Customer\CustomerDatabase;
use App\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * All Transactions (slice 12d): the current Tenant's POS Orders for a period, filtered, sorted and paged in the
 * database, with their totals. Read live from the Customer API's records (D2), so an order shows as soon as it is
 * processed. Each query reads `pos_orders` alone, its points and tier included (D12).
 */
final readonly class OrderLedger
{
    /** Rows fetched at a time while exporting. */
    private const EXPORT_BATCH = 1000;

    /**
     * The period the request asks for, up to today (D6), or null before the Tenant's first order.
     */
    public function period(Request $request): ?Period
    {
        $first = PosOrder::query()->min('business_date');

        return $first === null ? null : Period::fromRequest($request, BusinessDay::today(), CarbonImmutable::parse($first));
    }

    /**
     * How many orders the filtered, searched list holds, voided ones included: the list shows them.
     */
    public function count(Period $period, OrderQuery $query): int
    {
        return $this->orders($period, $query)->toBase()->count();
    }

    /**
     * The tabs' counts (CDP hi-fi v1.0 `transactions.html`, `tablefilter.js`): each what its tab would show under the
     * search and the other columns' filters, so All is the list's "Showing n"; and `total`, the period's orders before
     * any of them, its "of N". Voided orders count, as the list shows them.
     *
     * @return array{total: int, all: int, member: int, walkIn: int}
     */
    public function tabs(Period $period, OrderQuery $query): array
    {
        $count = fn (Builder $orders): object => $orders->toBase()->selectRaw('count(*) as orders, count(member_id) as members')->first();
        $total = $count($this->inPeriod($period));
        $others = $query->without(OrderColumn::Member);
        $counts = $others->narrows() ? $count($this->orders($period, $others)) : $total;

        return [
            'total' => (int) $total->orders,
            'all' => (int) $counts->orders,
            'member' => (int) $counts->members,
            'walkIn' => (int) $counts->orders - (int) $counts->members,
        ];
    }

    /**
     * One page of the filtered, sorted list. `$total` is the filtered count, from count().
     *
     * @return array{rows: list<array<string, mixed>>, page: int, lastPage: int, from: int, to: int, total: int}
     */
    public function page(Period $period, OrderQuery $query, int $total): array
    {
        $lastPage = max(1, (int) ceil($total / $query->perPage));
        $page = min($query->page, $lastPage);
        $offset = ($page - 1) * $query->perPage;
        $count = max(0, min($query->perPage, $total - $offset));
        // The page's orders are picked first, sorting their IDs alone, which the database can share between workers;
        // then only those are read with what a row shows (D12). A page in the list's second half is counted from its
        // end, in the opposite sort, so the last page is as quick to find as the first.
        $fromEnd = $offset > $total / 2;
        $ids = $query->sort($this->orders($period, $query), reversed: $fromEnd)
            ->offset($fromEnd ? $total - $offset - $count : $offset)
            ->limit($fromEnd ? $count : $query->perPage)
            ->pluck('pos_orders.id')
            ->all();
        $ids = $fromEnd ? array_reverse($ids) : $ids;
        $orders = PosOrder::query()->asRow()->whereIn('pos_orders.id', $ids)->get()->keyBy('id');
        $rows = array_map(fn (int $id): array => self::row($orders[$id]), $ids);

        return [
            'rows' => $rows,
            'page' => $page,
            'lastPage' => $lastPage,
            'from' => $rows === [] ? 0 : $offset + 1,
            'to' => $offset + count($rows),
            'total' => $total,
        ];
    }

    /**
     * The values a tick-list filter offers (D8): those of the period's orders, before any filter.
     *
     * @return array{outlet: list<string>, channel: list<string>, orderType: list<string>, tier: list<string>}
     */
    public function choices(Period $period): array
    {
        return [
            'outlet' => $this->valuesOf('outlet_id', $period),
            'channel' => $this->valuesOf('channel', $period),
            'orderType' => $this->valuesOf('order_type', $period),
            'tier' => $this->valuesOf('tier', $period),
        ];
    }

    /**
     * Every row of the filtered list in its sort, a batch at a time through a database cursor, so an export of
     * millions holds one batch in memory (D9).
     *
     * @param  Closure(array<string, mixed>): void  $each
     */
    public function each(Period $period, OrderQuery $query, Closure $each): void
    {
        $builder = $query->sort($this->rows($period, $query));
        $sql = $builder->toSql();
        $bindings = $builder->getBindings();

        CustomerDatabase::transaction(function () use ($sql, $bindings, $each): void {
            $connection = CustomerDatabase::connection();
            $connection->statement("declare order_export no scroll cursor for {$sql}", $bindings);

            do {
                $batch = PosOrder::hydrate(array_map(fn (object $row): array => (array) $row, $connection->select('fetch '.self::EXPORT_BATCH.' from order_export')));
                $batch->each(fn (PosOrder $order) => $each(self::row($order)));
            } while ($batch->count() === self::EXPORT_BATCH);

            $connection->statement('close order_export');
        });
    }

    /**
     * An order as a row of the list and the export.
     *
     * @return array<string, mixed>
     */
    public static function row(PosOrder $order): array
    {
        return [
            'id' => $order->id,
            'order' => $order->pos_order_id,
            'date' => $order->business_date->toDateString(),
            'completedAt' => $order->completed_at->toIso8601String(),
            'time' => $order->completed_at->setTimezone(BusinessDay::TIMEZONE)->format('H:i'),
            'dayPart' => $order->getAttribute('day_part'),
            'outlet' => $order->outlet_id,
            'channel' => $order->channel,
            'orderType' => $order->order_type,
            'status' => $order->getAttribute('status'),
            // How it was paid, each method once; none when the producer sent no payments.
            'payments' => $order->getAttribute('payment_methods') === null ? [] : explode(',', (string) $order->getAttribute('payment_methods')),
            'memberId' => $order->member_id,
            'memberCode' => $order->getAttribute('member_code'),
            'tier' => $order->tier,
            'items' => $order->items,
            'gross' => $order->gross,
            'promotionDiscount' => $order->promotion_discount,
            'voucherDiscount' => $order->voucher_discount,
            'serviceCharge' => $order->service_charge,
            'tax' => $order->tax,
            'total' => $order->collected,
            'refunded' => $order->refunded,
            // What the order came to after refunds, as a Member's Total Spent counts it: nothing for a voided order.
            'net' => $order->voided_at === null ? max(0, $order->collected - $order->refunded) : 0,
            'points' => $order->points_earned,
            'pointsSpent' => $order->points_spent,
            'pointsExpire' => $order->points_expire_on instanceof Carbon ? $order->points_expire_on->toDateString() : null,
            'capturedOffline' => $order->captured_offline,
            'currency' => $order->currency,
        ];
    }

    /**
     * A column's values among the period's orders, in order. Rather than read every order, it steps through the
     * Tenant's values in the column's index one at a time, and keeps those with an order in the period (D12): a few
     * reads a value, however many orders there are.
     *
     * @param  'outlet_id'|'channel'|'order_type'|'tier'  $column
     * @return list<string>
     */
    private function valuesOf(string $column, Period $period): array
    {
        $tenant = app(CurrentTenant::class)->id();
        $sql = <<<SQL
            with recursive tenant_values (value) as (
                (select {$column} from pos_orders where tenant_id = ? and {$column} is not null order by {$column} limit 1)
                union all
                select (
                    select {$column} from pos_orders where tenant_id = ? and {$column} > tenant_values.value order by {$column} limit 1
                )
                from tenant_values
                where tenant_values.value is not null
            )
            select value from tenant_values
            where value is not null and exists (
                select 1 from pos_orders
                where tenant_id = ? and {$column} = tenant_values.value and business_date between ? and ?
            )
            order by value
            SQL;

        return array_column(CustomerDatabase::connection()->select($sql, [
            $tenant, $tenant, $tenant, $period->start()->toDateString(), $period->end->toDateString(),
        ]), 'value');
    }

    /**
     * @return Builder<PosOrder>
     */
    private function inPeriod(Period $period): Builder
    {
        return PosOrder::query()
            ->where('pos_orders.business_date', '>=', $period->start()->toDateString())
            ->where('pos_orders.business_date', '<=', $period->end->toDateString());
    }

    /**
     * @return Builder<PosOrder>
     */
    private function orders(Period $period, OrderQuery $query): Builder
    {
        return $query->filter($this->inPeriod($period));
    }

    /**
     * The filtered orders with what a row shows beyond their columns.
     *
     * @return Builder<PosOrder>
     */
    private function rows(Period $period, OrderQuery $query): Builder
    {
        return $this->orders($period, $query)->asRow();
    }
}
