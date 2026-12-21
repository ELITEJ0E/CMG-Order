<?php

namespace App\Services\Cards\Adapters;

use App\Data\Cards\Area;
use App\Data\Cards\CardId;
use App\Data\Cards\HoursCardData;
use App\Data\Cards\MonthlyTrendCardData;
use App\Data\Cards\SameStoreTrendCardData;
use App\Data\Cards\TrendCardData;
use App\Services\Cards\AreaKpis;
use App\Services\Cards\CardAdapter;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Members\MemberMeasure;
use App\Services\Members\MemberScope;
use App\Services\Menu\MenuLedgerQuery;
use App\Services\Menu\TopItemsShare;
use App\Services\Operations\OperationsHours;
use App\Services\Operations\OperationsMeasure;
use App\Services\Outlets\OutletGrowth;
use App\Services\Rewards\RewardKpis;
use App\Services\Rewards\RewardMeasure;
use App\Services\Rewards\RewardMeasureBreakdown;
use App\Services\Sales\SalesKpis;
use App\Services\Sales\SalesMeasure;
use App\Services\Sales\SalesMetricsQuery;

/**
 * The trend cards: each its measure page's first panel, with the figures
 * that page gives it. Most are the measure's line through the period with
 * its Compare with measures (TrendCardData); Operations' times are drawn by
 * hour (HoursCardData), Member AOV Uplift by month (MonthlyTrendCardData),
 * Same-Store Growth by its own panel (SameStoreTrendCardData). Points
 * Outstanding's is Liability Against Member Sales, its value at each month's
 * end (MonthlyTrendCardData).
 *
 * The measure's figure comes from AreaKpis, as its KPI card's does, so the
 * two cards share one read.
 */
final class TrendCards implements CardAdapter
{
    private const SUFFIX = '.trend';

    public function __construct(
        private readonly AreaKpis $areaKpis,
        private readonly OperationsHours $operationsHours,
        private readonly RewardKpis $rewardKpis,
        private readonly SalesKpis $salesKpis,
        private readonly OutletGrowth $outletGrowth,
        private readonly SalesMetricsQuery $salesMetrics,
        private readonly MenuLedgerQuery $menuLedger,
        private readonly TopItemsShare $topItemsShare,
        private readonly RewardMeasureBreakdown $rewardBreakdown,
    ) {}

    public static function cards(): array
    {
        $cards = [];

        foreach (AreaKpis::measures() as $area => $measures) {
            $area = Area::from($area);

            foreach ($measures as $measure) {
                $cards[] = AreaKpis::card($area, $measure, self::SUFFIX);
            }

            $cards = [...$cards, ...match ($area) {
                Area::Operations => [CardId::OutletsSameStoreGrowthTrend, CardId::OutletsSalesPerOutletTrend],
                Area::Menu => [CardId::MenuTop10ItemsShareTrend],
                Area::Rewards => [CardId::RewardsLiabilityAgainstMemberSales],
                default => [],
            }];
        }

        return array_values(array_filter($cards));
    }

    /** @return array<string, TrendCardData|HoursCardData|MonthlyTrendCardData|SameStoreTrendCardData> */
    public function resolve(array $cards, DashboardFilters $filters): array
    {
        $figures = [];
        $asked = fn (?CardId $card) => $card !== null && in_array($card, $cards, true);

        foreach (AreaKpis::measures() as $area => $measures) {
            $area = Area::from($area);
            $mine = array_filter($measures, fn ($measure) => $asked(AreaKpis::card($area, $measure, self::SUFFIX)));

            if ($mine === []) {
                continue;
            }

            $metrics = $this->areaKpis->for($area, $filters)['metrics'];

            foreach ($mine as $measure) {
                $metric = $metrics[$measure->metricId()];

                $figures[AreaKpis::card($area, $measure, self::SUFFIX)->value] = match (true) {
                    $measure instanceof OperationsMeasure && $measure->lifecycleColumn() !== null => new HoursCardData(
                        $metric,
                        ...$this->operationsHours->for($filters, $measure),
                    ),
                    $measure === RewardMeasure::MemberAovUplift => new MonthlyTrendCardData($metric, $this->rewardKpis->monthlyUplift($filters)),
                    default => new TrendCardData($metric, $this->compare($measure, $metrics, $filters)),
                };
            }
        }

        if ($asked(CardId::OutletsSameStoreGrowthTrend)) {
            $performance = $this->salesMetrics->outletPerformance($filters);

            $figures[CardId::OutletsSameStoreGrowthTrend->value] = new SameStoreTrendCardData(
                $this->outletGrowth->sameStoreMetric($filters),
                $performance['sameStoreNet'],
                $performance['sameStoreComparableOutletCount'],
                count($performance['outlets']),
            );
        }

        if ($asked(CardId::OutletsSalesPerOutletTrend)) {
            $figures[CardId::OutletsSalesPerOutletTrend->value] = new TrendCardData($this->outletGrowth->salesPerOutlet($filters)['metric']);
        }

        if ($asked(CardId::MenuTop10ItemsShareTrend)) {
            $figures[CardId::MenuTop10ItemsShareTrend->value] = new TrendCardData(
                $this->topItemsShare->metric($filters, $this->menuLedger->for($filters)),
            );
        }

        if ($asked(CardId::RewardsLiabilityAgainstMemberSales)) {
            $figures[CardId::RewardsLiabilityAgainstMemberSales->value] = new MonthlyTrendCardData(
                $this->areaKpis->for(Area::Rewards, $filters)['metrics'][RewardMeasure::PointsOutstanding->metricId()],
                $this->rewardBreakdown->monthlyLiability(MemberScope::of($filters)),
            );
        }

        return $figures;
    }

    /**
     * The measures the line can be set beside, as its page offers them:
     * from the area's figures, but Orders beside New Members, a point a day
     * in the Members scope.
     *
     * @param  array<string, mixed>  $metrics
     * @return array<string, mixed>
     */
    private function compare(object $measure, array $metrics, DashboardFilters $filters): array
    {
        if (! $measure instanceof SalesMeasure && ! $measure instanceof MemberMeasure && ! $measure instanceof RewardMeasure) {
            return [];
        }

        $compare = [];

        foreach ($measure->compareWith() as $id) {
            $compare[$id] = $id === 'orders' && $measure instanceof MemberMeasure
                ? $this->salesKpis->dailyOrders(MemberScope::of($filters))
                : $metrics[$id];
        }

        return $compare;
    }
}
