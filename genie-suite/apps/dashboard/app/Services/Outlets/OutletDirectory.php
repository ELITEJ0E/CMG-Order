<?php

namespace App\Services\Outlets;

use App\Models\Core\DimOutlet;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\Mart\Mart;
use App\Services\Dashboard\Mart\MartQuery;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * What the Dashboard knows of each outlet in scope, from `core.dim_outlets`:
 * the name the Tenant shows, the region it reports under, and when it opened
 * and stopped trading. An outlet with no open date counts as open since
 * 2020-01-01, so it is mature (HH POS has no store open date).
 */
class OutletDirectory
{
    public const UNASSIGNED_REGION = 'Unassigned';

    /** The open date assumed when the source has none. */
    public const ASSUMED_OPEN_DATE = '2020-01-01';

    public function __construct(private readonly MartQuery $martQuery) {}

    /**
     * Every outlet in scope, or only those named, by source outlet id.
     *
     * @param  list<string>|null  $outletIds
     * @return array<string, array{name: string, region: string, opened: Carbon, openedKnown: bool, stopped: Carbon|null}>
     */
    public function for(DashboardFilters $filters, ?array $outletIds = null): array
    {
        $query = $this->martQuery->builder(Mart::DimOutlet, $filters);

        if ($outletIds !== null) {
            $query->whereIn('source_outlet_id', array_values(array_map('strval', $outletIds)));
        }

        return $query
            ->get(['source_outlet_id', 'outlet_name', 'display_name', 'region_name', 'override_region', 'start_operation_date', 'stop_operation_date'])
            ->mapWithKeys(fn (DimOutlet $outlet) => [(string) $outlet->source_outlet_id => [
                'name' => $outlet->displayedName(),
                'region' => $outlet->region() ?? self::UNASSIGNED_REGION,
                'opened' => self::day($outlet->start_operation_date) ?? Carbon::parse(self::ASSUMED_OPEN_DATE),
                'openedKnown' => $outlet->start_operation_date !== null,
                'stopped' => self::day($outlet->stop_operation_date),
            ]])
            ->all();
    }

    /**
     * How many of the Tenant's outlets trade on the day: every outlet but those
     * stopped before it, whatever the filters. The rail shows it under the
     * Tenant's name.
     */
    public static function tradingCount(int $tenantId, CarbonInterface $on): int
    {
        return DimOutlet::forTenant($tenantId)
            ->where(fn ($query) => $query
                ->whereNull('stop_operation_date')
                ->orWhere('stop_operation_date', '>=', $on->toDateString()))
            ->count();
    }

    /** A mutable start of day, as the mart date windows take. */
    private static function day(?CarbonInterface $date): ?Carbon
    {
        return $date === null ? null : Carbon::instance($date)->startOfDay();
    }
}
