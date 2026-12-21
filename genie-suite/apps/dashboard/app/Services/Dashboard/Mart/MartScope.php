<?php

namespace App\Services\Dashboard\Mart;

use App\Services\Dashboard\BusinessDay;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\LiveHour;
use App\Services\Warehouse\TenantNotPlaced;
use Illuminate\Database\Eloquent\Builder;

/**
 * The one seam that scopes any mart query: tenant, then whichever dimensions
 * the mart supports, then the date predicate for its grain. Replaces the ~15
 * hand-written copies of this block that existed across DailyMartQuery,
 * MonthlyMartQuery, HybridMartQuery, and four `filteredQuery` overrides whose
 * only purpose was dropping dimensions a particular mart doesn't have.
 *
 * Under a Today period, a single earlier day (its comparison, the same day a
 * year before) is read from the mart's hourly form up to the hour today's
 * figures reach, so both days cover the same hours (HITL 39).
 */
final class MartScope
{
    public function __construct(private readonly LiveHour $liveHour) {}

    public function apply(
        Mart $mart,
        DashboardFilters $filters,
        ?DateWindow $window = null,
        DimensionSet $dimensions = DimensionSet::All,
    ): Builder {
        $window ??= DateWindow::forFilters($filters, $mart->descriptor()->grain);
        $throughHour = $this->throughHour($mart, $filters, $window);

        if ($throughHour !== null) {
            $mart = $mart->hourly();
        }

        $descriptor = $mart->descriptor();

        // Deny by default: a missing or non-positive tenant never becomes an
        // unscoped, cross-tenant query (ADR-002: dashboard/AI queries must
        // filter WHERE tenant_id = ?). With no Tenant there is no warehouse to
        // read either, so it fails loudly rather than returning nothing.
        $tenantId = $filters->tenantId();

        if ($tenantId === null || $tenantId <= 0) {
            throw TenantNotPlaced::none($tenantId);
        }

        // The Tenant's rows, in the Tenant's warehouse (its placement).
        /** @var Builder $query */
        $query = $descriptor->model::forTenant($tenantId);

        if ($descriptor->hasOutlet && $dimensions !== DimensionSet::TenantOnly) {
            $outletIds = $filters->outletIds();

            if ($outletIds !== []) {
                $query->whereIn('outlet_id', $outletIds);
            }
        }

        if ($descriptor->hasChannel && $dimensions === DimensionSet::All) {
            $channelIds = $filters->channelIds();

            if ($channelIds !== []) {
                $query->whereIn('channel', $channelIds);
            }
        }

        if ($descriptor->hasOrderType && $dimensions === DimensionSet::All) {
            $orderTypeIds = $filters->orderTypeIds();

            if ($orderTypeIds !== []) {
                $query->whereIn('order_type', $orderTypeIds);
            }
        }

        $descriptor->grain->apply($query, $window);

        if ($throughHour !== null) {
            $query->where('hour', '<=', $throughHour);
        }

        return $query;
    }

    /** The last hour to read `$window`'s day through, or null to read it whole. */
    private function throughHour(Mart $mart, DashboardFilters $filters, DateWindow $window): ?int
    {
        $day = $window->day();
        $tenantId = $filters->tenantId();

        if (! $filters->periodIsToday || $day === null || $mart->hourly() === null
            || $tenantId === null || $tenantId <= 0 || ! $day->lessThan(BusinessDay::today())) {
            return null;
        }

        return $this->liveHour->for($tenantId);
    }
}
