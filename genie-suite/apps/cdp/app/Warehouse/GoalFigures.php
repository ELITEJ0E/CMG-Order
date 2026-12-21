<?php

namespace App\Warehouse;

use App\Tenancy\CurrentTenant;
use App\Tenancy\TenantNotSet;
use Illuminate\Database\Query\Builder;

/**
 * What a Campaign's goal is judged on (CDP prototype v1.1 `campaign.html` Goal Result, K6b), for the current Tenant,
 * as of the last Closed Day: from the Visits of the Members it reached (`cdp_campaign_member_visits`), or, for a goal
 * that counts every Member order, messaged or not, from the orders by day and hour. Dates are business dates.
 */
final readonly class GoalFigures
{
    public const VISITS = 'cdp_campaign_member_visits';

    public function __construct(private CurrentTenant $tenant) {}

    /**
     * The average order of the Members it messaged, in sen: the 4 weeks before each one's first message, and the 14
     * days from it.
     *
     * @return array{before: float|null, after: float|null}
     *
     * @throws TenantNotSet
     */
    public function averageOrder(int $campaignId): array
    {
        $row = $this->messagedVisits($campaignId)
            ->selectRaw('avg(collected) filter (where business_date between messaged_on - 28 and messaged_on - 1) as before')
            ->selectRaw('avg(collected) filter (where business_date between messaged_on and messaged_on + 13) as after')
            ->first();

        return ['before' => self::float($row?->before), 'after' => self::float($row?->after)];
    }

    /**
     * Orders per Member it messaged, a month: the 30 days before its first message, and the 30 days from each one's.
     *
     * @return array{before: float|null, after: float|null}
     *
     * @throws TenantNotSet
     */
    public function ordersPerMember(int $campaignId, string $startedOn): array
    {
        $members = $this->messagedVisits($campaignId)->distinct()->count('member_id');

        if ($members === 0) {
            return ['before' => null, 'after' => null];
        }

        $row = $this->messagedVisits($campaignId)
            ->selectRaw('count(*) filter (where business_date between ?::date - 30 and ?::date - 1) as before', [$startedOn, $startedOn])
            ->selectRaw('count(*) filter (where business_date between messaged_on and messaged_on + 29) as after')
            ->first();

        return ['before' => (int) $row->before / $members, 'after' => (int) $row->after / $members];
    }

    /**
     * The new Members it messaged (joined in the 30 days before their message) whose second order came within 30 days
     * of joining, on or after the message.
     *
     * @throws TenantNotSet
     */
    public function secondOrders(int $campaignId): int
    {
        return $this->messagedVisits($campaignId)
            ->whereRaw('joined_on >= messaged_on - 30')
            ->whereRaw('business_date between joined_on and joined_on + 30')
            ->groupBy('member_id')
            ->havingRaw('count(*) >= 2 and max(business_date) >= min(messaged_on)')
            ->select('member_id')
            ->get()
            ->count();
    }

    /**
     * The Members who joined on or after its first day and then had an order credited to it, and that share of its
     * credited orders.
     *
     * @return array{members: int, share: float|null}
     *
     * @throws TenantNotSet
     */
    public function newMembers(int $campaignId, string $startedOn): array
    {
        $row = $this->visits()->where('campaign_id', $campaignId)->where('credited', true)
            ->selectRaw('count(distinct member_id) filter (where joined_on >= ?::date) as members', [$startedOn])
            ->selectRaw('count(*) filter (where joined_on >= ?::date) as new_orders', [$startedOn])
            ->selectRaw('count(*) as orders')
            ->first();
        $orders = (int) ($row->orders ?? 0);

        return ['members' => (int) ($row->members ?? 0), 'share' => $orders === 0 ? null : (int) $row->new_orders / $orders];
    }

    /**
     * Members' orders in the given hours (the hour they were completed in) on the given ISO weekdays (all when none), a
     * week on average: the 4 weeks before `$startedOn`, and from it to `$until`.
     *
     * @param  list<int>  $hours
     * @param  list<int>  $weekdays
     * @return array{before: float|null, after: float|null}
     *
     * @throws TenantNotSet
     */
    public function weeklyOrdersAt(array $hours, array $weekdays, string $startedOn, string $until): array
    {
        $query = WarehouseDatabase::forTenant(OrderHabits::HOURLY, $this->tenant->id())->whereIn('hour', $hours);

        if ($weekdays !== []) {
            $query->whereIn(WarehouseDatabase::connection()->raw('extract(isodow from business_date)::int'), $weekdays);
        }

        return $this->weekly($query, 'member_orders', $startedOn, $until);
    }

    /**
     * Members' Gross Sales at one outlet, in sen, a week on average: the 4 weeks before `$startedOn`, and from it to
     * `$until`.
     *
     * @return array{before: float|null, after: float|null}
     *
     * @throws TenantNotSet
     */
    public function weeklySalesAt(string $outletId, string $startedOn, string $until): array
    {
        return $this->weekly($this->ordersDaily()->where('outlet_id', $outletId), 'member_gross_sales', $startedOn, $until);
    }

    /**
     * Members' Gross Sales, in sen, from `$from` to `$until`, and over the same weekdays a year before (364 days).
     *
     * @return array{before: int, after: int}
     *
     * @throws TenantNotSet
     */
    public function salesOnAndAYearBefore(string $from, string $until): array
    {
        $row = $this->ordersDaily()
            ->selectRaw('coalesce(sum(member_gross_sales) filter (where business_date between ?::date and ?::date), 0) as after', [$from, $until])
            ->selectRaw('coalesce(sum(member_gross_sales) filter (where business_date between ?::date - 364 and ?::date - 364), 0) as before', [$from, $until])
            ->first();

        return ['before' => (int) ($row->before ?? 0), 'after' => (int) ($row->after ?? 0)];
    }

    /**
     * @return array{before: float|null, after: float|null}
     */
    private function weekly(Builder $query, string $column, string $startedOn, string $until): array
    {
        $days = (int) round((strtotime($until) - strtotime($startedOn)) / 86_400) + 1;
        $row = $query
            ->selectRaw("coalesce(sum({$column}) filter (where business_date between ?::date - 28 and ?::date - 1), 0) as before", [$startedOn, $startedOn])
            ->selectRaw("coalesce(sum({$column}) filter (where business_date between ?::date and ?::date), 0) as after", [$startedOn, $until])
            ->first();

        return ['before' => (int) ($row->before ?? 0) / 4, 'after' => $days < 1 ? null : (int) ($row->after ?? 0) * 7 / $days];
    }

    /**
     * @throws TenantNotSet
     */
    private function messagedVisits(int $campaignId): Builder
    {
        return $this->visits()->where('campaign_id', $campaignId)->whereNotNull('messaged_on');
    }

    /**
     * @throws TenantNotSet
     */
    private function visits(): Builder
    {
        return WarehouseDatabase::forTenant(self::VISITS, $this->tenant->id());
    }

    /**
     * @throws TenantNotSet
     */
    private function ordersDaily(): Builder
    {
        return WarehouseDatabase::forTenant(LifecycleHistory::ORDERS, $this->tenant->id());
    }

    private static function float(mixed $value): ?float
    {
        return $value === null ? null : (float) $value;
    }
}
