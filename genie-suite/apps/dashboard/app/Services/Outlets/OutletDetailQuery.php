<?php

namespace App\Services\Outlets;

use App\Data\Outlets\OutletDetailData;
use App\Models\Core\DimOutlet;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Dashboard\Mart\DateWindow;
use App\Services\Dashboard\Mart\Mart;
use App\Services\Dashboard\Mart\MartQuery;
use Illuminate\Support\Carbon;

/**
 * One outlet's record for Outlet Details: who it is, whether it trades, and
 * when it last reported. The page's figures come from the shared measures
 * (SalesKpis, OperationsKpis) with the outlet pinned.
 */
class OutletDetailQuery
{
    public function __construct(private readonly MartQuery $martQuery) {}

    public function detail(DashboardFilters $filters, string $outletId): ?OutletDetailData
    {
        /** @var DimOutlet|null $outlet */
        $outlet = $this->martQuery->builder(Mart::DimOutlet, $filters)
            ->where('source_outlet_id', $outletId)
            ->first();

        if ($outlet === null) {
            return null;
        }

        $lastReported = $this->martQuery
            ->builder(Mart::DailySales, $filters->withPinnedOutlet($outletId), DateWindow::open())
            ->max('business_date');

        return new OutletDetailData(
            id: $outletId,
            name: $outlet->displayedName(),
            region: $outlet->region(),
            trading: $outlet->stop_operation_date === null || $outlet->stop_operation_date->isFuture(),
            openedOn: $outlet->start_operation_date?->toDateString(),
            lastReportedDay: $lastReported === null ? null : Carbon::parse($lastReported)->toDateString(),
        );
    }
}
