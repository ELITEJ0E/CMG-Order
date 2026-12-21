<?php

namespace App\Services\Outlets;

use App\Data\Outlets\OutletDetailData;
use App\Data\Sales\MixRowData;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Sales\SalesKpis;
use App\Services\Sales\SalesMix;
use App\Services\Sales\SalesMixLens;
use Illuminate\Support\Arr;

/**
 * An outlet's core content (hi-fi v0.1, Outlet Details): the outlet, the
 * figures on its trend, and the channels it sold through for its Profile.
 * Outlet Details and the outlet slide-in both read it, so the two agree.
 */
final class OutletSummary
{
    /** The figures on the Outlet Trend. */
    public const FIGURES = ['netSales', 'grossProfit', 'orders', 'aov'];

    public function __construct(
        private readonly OutletDetailQuery $outletDetailQuery,
        private readonly SalesKpis $salesKpis,
        private readonly SalesMix $salesMix,
    ) {}

    /**
     * @return array{outlet: OutletDetailData, metrics: array<string, mixed>, channelMix: list<MixRowData>}|null
     */
    public function for(DashboardFilters $filters, string $outletId): ?array
    {
        $outlet = $this->outletDetailQuery->detail($filters, $outletId);

        if ($outlet === null) {
            return null;
        }

        $pinned = $filters->withPinnedOutlet($outletId);

        return [
            'outlet' => $outlet,
            'metrics' => Arr::only($this->salesKpis->for($pinned), self::FIGURES),
            'channelMix' => $this->salesMix->for($pinned, SalesMixLens::Channel),
        ];
    }
}
