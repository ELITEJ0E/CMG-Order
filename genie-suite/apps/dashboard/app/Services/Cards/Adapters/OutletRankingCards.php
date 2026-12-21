<?php

namespace App\Services\Cards\Adapters;

use App\Data\Cards\CardId;
use App\Data\Outlets\OutletRankingData;
use App\Services\Cards\CardAdapter;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Outlets\OutletRanking;
use App\Services\Sales\SalesMetricsQuery;

/** Outlet Ranking: the top and bottom outlets by each of its Rank By measures. */
final class OutletRankingCards implements CardAdapter
{
    public function __construct(private readonly SalesMetricsQuery $salesMetricsQuery) {}

    public static function cards(): array
    {
        return [CardId::OutletsRanking];
    }

    /** @return array<string, array<string, OutletRankingData>> */
    public function resolve(array $cards, DashboardFilters $filters): array
    {
        return [CardId::OutletsRanking->value => OutletRanking::of($this->salesMetricsQuery->outletPerformance($filters)['outlets'])];
    }
}
