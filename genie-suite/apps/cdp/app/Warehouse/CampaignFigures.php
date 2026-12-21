<?php

namespace App\Warehouse;

use App\Campaigns\CampaignFunnel;
use App\Tenancy\CurrentTenant;
use App\Tenancy\TenantNotSet;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;

/**
 * A Campaign's, or an Automation's, figures beyond its results' sums (CDP prototype v1.1, K3), for the current Tenant
 * only, as of the last Closed Day: From Message to Order by Members, each once (`cdp_campaign_members`); what became
 * of its messages, by channel, status and reason (`cdp_campaign_deliveries`); and its trend by day. Each split (by
 * send, channel or day) adds up to the whole: a Member is counted by the first message it sent them.
 */
final class CampaignFigures
{
    public const MEMBERS = 'cdp_campaign_members';

    public const DELIVERIES = 'cdp_campaign_deliveries';

    public const ORDERS = 'cdp_campaign_orders';

    public function __construct(private readonly CurrentTenant $tenant) {}

    /**
     * Each Campaign's funnel, with only the Campaigns that messaged anyone.
     *
     * @param  list<int>  $campaignIds
     * @return Collection<int, CampaignFunnel> keyed by Campaign ID
     *
     * @throws TenantNotSet
     */
    public function funnels(array $campaignIds): Collection
    {
        return $this->funnelBy(OutreachKey::Campaign, $campaignIds);
    }

    /**
     * Each Automation's funnel, over all its runs, or over the Members it first messaged in the days given.
     *
     * @param  list<int>  $automationIds
     * @param  array{0: string, 1: string}|null  $days  from and until, business dates
     * @return Collection<int, CampaignFunnel> keyed by Automation ID
     *
     * @throws TenantNotSet
     */
    public function automationFunnels(array $automationIds, ?array $days = null): Collection
    {
        return $this->funnelBy(OutreachKey::Automation, $automationIds, $days);
    }

    /**
     * The messages each Automation sent in the days given, on every channel (K8c, Sent This Month): its Deliveries
     * sent, and delivered, as of the last Closed Day. Only those with any.
     *
     * @param  list<int>  $automationIds
     * @param  array{0: string, 1: string}  $days  from and until, business dates
     * @return Collection<int, int> keyed by Automation ID
     *
     * @throws TenantNotSet
     */
    public function automationsSent(array $automationIds, array $days): Collection
    {
        if ($automationIds === []) {
            return collect();
        }

        return self::within($this->sentDeliveries()->whereIn('automation_id', $automationIds), 'day', $days)
            ->selectRaw('automation_id, sum(deliveries) as sent')->groupBy('automation_id')->get()
            ->mapWithKeys(fn (object $row): array => [(int) $row->automation_id => (int) $row->sent]);
    }

    /**
     * An Automation's funnel by the month its Members were first messaged (K8c, By Trigger Month), keyed by `YYYY-MM`.
     *
     * @return Collection<string, CampaignFunnel>
     *
     * @throws TenantNotSet
     */
    public function automationFunnelsByMonth(int $automationId): Collection
    {
        return $this->funnelRows($this->members()->where('automation_id', $automationId), "to_char(messaged_on, 'YYYY-MM')", 'month')
            ->mapWithKeys(fn (object $row): array => [(string) $row->month => CampaignFunnel::fromRow($row)]);
    }

    /**
     * One Campaign's or Automation's funnel split by `channel` (of the first message) or `broadcast_id` (its send).
     *
     * @param  'channel'|'broadcast_id'  $by
     * @param  array{0: string, 1: string}|null  $days  only the Members first messaged in these days
     * @return Collection<string|int, CampaignFunnel>
     *
     * @throws TenantNotSet
     */
    public function funnelSplit(OutreachKey $key, int $id, string $by, ?array $days = null): Collection
    {
        return $this->funnelRows(self::within($this->members()->where($key->column(), $id), 'messaged_on', $days), $by)
            ->mapWithKeys(fn (object $row): array => [$row->{$by} => CampaignFunnel::fromRow($row)]);
    }

    /**
     * Its sales split by `channel` (the message an order is credited to) or `broadcast_id` (its send), in sen. An order
     * credited by its Voucher copy alone has no channel, so the channels may add up to less than the whole.
     *
     * @param  'channel'|'broadcast_id'  $by
     * @param  array{0: string, 1: string}|null  $days  only the orders credited to the sends that went out in these days
     * @return Collection<string|int, int>
     *
     * @throws TenantNotSet
     */
    public function salesSplit(OutreachKey $key, int $id, string $by, ?array $days = null): Collection
    {
        return $this->ofSendsIn($this->scoped(self::ORDERS)->where($key->column(), $id), $key, $id, $days)->whereNotNull($by)
            ->selectRaw("{$by}, sum(sales) as sales")->groupBy($by)->get()
            ->mapWithKeys(fn (object $row): array => [$row->{$by} => (int) $row->sales]);
    }

    /**
     * What its messages cost, split by `channel` or `broadcast_id` (its send), in sen with fractions of a sen.
     *
     * @param  'channel'|'broadcast_id'  $by
     * @param  array{0: string, 1: string}|null  $days  only what the messages of the sends that went out in these days cost
     * @return Collection<string|int, float>
     *
     * @throws TenantNotSet
     */
    public function costSplit(OutreachKey $key, int $id, string $by, ?array $days = null): Collection
    {
        return $this->ofSendsIn($this->scoped(self::DELIVERIES)->where($key->column(), $id), $key, $id, $days)->whereNotNull($by)
            ->selectRaw("{$by}, sum(cost) as cost")->groupBy($by)->get()
            ->mapWithKeys(fn (object $row): array => [$row->{$by} => (float) $row->cost]);
    }

    /**
     * What became of its messages: Deliveries and cost by channel, status and reason, all days summed. Cost in sen,
     * with fractions of a sen.
     *
     * @param  array{0: string, 1: string}|null  $days  only these days'
     * @return list<array{channel: string, status: string, reason: string|null, deliveries: int, cost: float}>
     *
     * @throws TenantNotSet
     */
    public function deliveries(OutreachKey $key, int $id, ?array $days = null): array
    {
        return self::within($this->scoped(self::DELIVERIES)->where($key->column(), $id), 'day', $days)
            ->selectRaw('channel, status, reason, sum(deliveries) as deliveries, sum(cost) as cost')
            ->groupBy('channel', 'status', 'reason')
            ->orderBy('channel')->orderBy('status')->orderBy('reason')
            ->get()
            ->map(fn (object $row): array => [
                'channel' => $row->channel,
                'status' => $row->status,
                'reason' => $row->reason,
                'deliveries' => (int) $row->deliveries,
                'cost' => (float) $row->cost,
            ])->all();
    }

    /**
     * Its trend by business date, from its first message to the as-of date: Members first messaged that day, Members
     * whose first order after it fell that day, the orders credited to it that day with their sales, Voucher discount
     * and cash vouchers paid, and what its messages cost that day.
     * Days with none of them are left out. Given days (an Automation's month, K8c), only the Members first messaged in
     * them, so its Response Rate ends where the month's does; and only the orders and messages of the runs that went
     * out in them, each by its own date, so its sales and ROI end where the month's Cost and Return does (runs by
     * `sent_on`, as Campaign Performance counts them).
     *
     * @param  array{0: string, 1: string}|null  $only  from and until, business dates
     * @return list<array{date: CarbonImmutable, messaged: int, ordered: int, orders: int, sales: int, discount: int, cashPaid: int, cost: float}>
     *
     * @throws TenantNotSet
     */
    public function trend(OutreachKey $key, int $id, ?array $only = null): array
    {
        $days = [];
        $add = function (string $date, string $field, int|float $value) use (&$days): void {
            $days[$date] ??= ['messaged' => 0, 'ordered' => 0, 'orders' => 0, 'sales' => 0, 'discount' => 0, 'cashPaid' => 0, 'cost' => 0.0];
            $days[$date][$field] += $value;
        };
        $day = fn (object $row): string => substr((string) $row->date, 0, 10);

        self::within($this->members()->where($key->column(), $id), 'messaged_on', $only)->selectRaw('messaged_on as date, count(*) as messaged')->groupBy('messaged_on')->get()
            ->each(fn (object $row) => $add($day($row), 'messaged', (int) $row->messaged));
        self::within($this->members()->where($key->column(), $id), 'messaged_on', $only)->where('ordered_after', true)->whereNotNull('first_ordered_on')
            ->selectRaw('first_ordered_on as date, count(*) as ordered')->groupBy('first_ordered_on')->get()
            ->each(fn (object $row) => $add($day($row), 'ordered', (int) $row->ordered));
        $this->ofSendsIn($this->scoped(self::ORDERS)->where($key->column(), $id), $key, $id, $only)
            ->selectRaw('business_date as date, count(*) as orders, sum(sales) as sales, sum(voucher_discount) as discount, sum(cash_voucher_paid) as cash_paid')
            ->groupBy('business_date')->get()
            ->each(function (object $row) use ($add, $day): void {
                $add($day($row), 'orders', (int) $row->orders);
                $add($day($row), 'sales', (int) $row->sales);
                $add($day($row), 'discount', (int) $row->discount);
                $add($day($row), 'cashPaid', (int) $row->cash_paid);
            });
        $this->ofSendsIn($this->scoped(self::DELIVERIES)->where($key->column(), $id), $key, $id, $only)->selectRaw('day as date, sum(cost) as cost')->groupBy('day')->get()
            ->each(fn (object $row) => $add($day($row), 'cost', (float) $row->cost));

        ksort($days);

        return array_map(
            fn (string $date, array $figures): array => ['date' => CarbonImmutable::parse($date), ...$figures],
            array_keys($days),
            array_values($days),
        );
    }

    /**
     * The orders credited to each Campaign, all time, summed: for a self-promote Campaign, which sends nothing and so
     * has no row in the results mart. Only the Campaigns with any.
     *
     * @param  list<int>  $campaignIds
     * @return Collection<int, array{orders: int, sales: int, discount: int, cashPaid: int}> keyed by Campaign ID
     *
     * @throws TenantNotSet
     */
    public function orderTotals(array $campaignIds): Collection
    {
        if ($campaignIds === []) {
            return collect();
        }

        return $this->scoped(self::ORDERS)->whereIn('campaign_id', $campaignIds)
            ->selectRaw('campaign_id, count(*) as orders, sum(sales) as sales, sum(voucher_discount) as discount, sum(cash_voucher_paid) as cash_paid')
            ->groupBy('campaign_id')->get()
            ->mapWithKeys(fn (object $row): array => [(int) $row->campaign_id => [
                'orders' => (int) $row->orders,
                'sales' => (int) $row->sales,
                'discount' => (int) $row->discount,
                'cashPaid' => (int) $row->cash_paid,
            ]]);
    }

    /**
     * @param  list<int>  $ids
     * @param  array{0: string, 1: string}|null  $days
     * @return Collection<int, CampaignFunnel>
     *
     * @throws TenantNotSet
     */
    private function funnelBy(OutreachKey $key, array $ids, ?array $days = null): Collection
    {
        if ($ids === []) {
            return collect();
        }

        $column = $key->column();

        return $this->funnelRows(self::within($this->members()->whereIn($column, $ids), 'messaged_on', $days), $column)
            ->mapWithKeys(fn (object $row): array => [(int) $row->{$column} => CampaignFunnel::fromRow($row)]);
    }

    /**
     * The funnel's counts by a column, or by an expression named `$as`.
     *
     * @return Collection<int, object>
     */
    private function funnelRows(Builder $members, string $by, ?string $as = null): Collection
    {
        $as ??= $by;

        return $members->selectRaw(<<<SQL
            {$by} as {$as},
            count(*) as messaged,
            count(*) filter (where ordered_after) as ordered_after,
            count(*) filter (where used_voucher) as used_voucher,
            count(*) filter (where opted_out) as opted_out
            SQL)
            ->groupByRaw($by)
            ->get();
    }

    /**
     * The Deliveries that went out: sent, or delivered.
     *
     * @throws TenantNotSet
     */
    private function sentDeliveries(): Builder
    {
        return $this->scoped(self::DELIVERIES)->whereIn('status', ['sent', 'delivered']);
    }

    /**
     * The rows of the days given, from and until, or all of them.
     *
     * @param  array{0: string, 1: string}|null  $days
     */
    private static function within(Builder $query, string $column, ?array $days): Builder
    {
        return $days === null ? $query : $query->whereBetween($column, $days);
    }

    /**
     * The rows of its sends that went out in the days given (`cdp_campaign_results` by `sent_on`), or all of them: a
     * month's orders and messages are those of the month's sends, whenever they fell.
     *
     * @param  array{0: string, 1: string}|null  $days
     *
     * @throws TenantNotSet
     */
    private function ofSendsIn(Builder $query, OutreachKey $key, int $id, ?array $days): Builder
    {
        if ($days === null) {
            return $query;
        }

        return $query->whereIn($key->send(), $this->scoped(CampaignResults::MART)->where($key->column(), $id)->whereBetween('sent_on', $days)->select($key->send()));
    }

    /**
     * @throws TenantNotSet
     */
    private function members(): Builder
    {
        return $this->scoped(self::MEMBERS);
    }

    /**
     * @throws TenantNotSet
     */
    private function scoped(string $mart): Builder
    {
        return WarehouseDatabase::forTenant($mart, $this->tenant->id());
    }
}
