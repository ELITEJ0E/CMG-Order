<?php

namespace App\Services\Cards\Adapters;

use App\Data\Cards\Area;
use App\Data\Cards\CardId;
use App\Services\Breakdown\BreakdownDimension;
use App\Services\Cards\AreaKpis;
use App\Services\Cards\CardAdapter;
use App\Services\Dashboard\DashboardFilters;
use App\Services\Members\MemberMeasure;
use App\Services\Members\MemberMeasureBreakdown;
use App\Services\Members\MemberScope;
use App\Services\Menu\MenuLedgerQuery;
use App\Services\Menu\MenuMeasure;
use App\Services\Menu\MenuMeasureBreakdown;
use App\Services\Menu\TopItemsShare;
use App\Services\Operations\OperationsMeasure;
use App\Services\Operations\OperationsMeasureBreakdown;
use App\Services\Outlets\OutletGrowth;
use App\Services\Rewards\RewardMeasure;
use App\Services\Rewards\RewardMeasureBreakdown;
use App\Services\Sales\SalesMeasure;
use App\Services\Sales\SalesMeasureBreakdown;
use App\Services\Sales\SalesMetricsQuery;

/**
 * The breakdown cards: each its measure page's breakdown panel, with the
 * rows that page gives it. A measure's rows are keyed by dimension (its
 * page's tabs), from its area's breakdown service under the filters its page
 * uses (the Members scope on Members and Rewards). Same-Store Growth and
 * Sales per Outlet are by region; Top 10 Items' Share is its items and its
 * outlets.
 */
final class BreakdownCards implements CardAdapter
{
    private const SUFFIX = '.breakdown';

    public function __construct(
        private readonly SalesMeasureBreakdown $sales,
        private readonly OperationsMeasureBreakdown $operations,
        private readonly MenuMeasureBreakdown $menu,
        private readonly MemberMeasureBreakdown $members,
        private readonly RewardMeasureBreakdown $rewards,
        private readonly OutletGrowth $outletGrowth,
        private readonly SalesMetricsQuery $salesMetrics,
        private readonly MenuLedgerQuery $menuLedger,
        private readonly TopItemsShare $topItemsShare,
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
                Area::Operations => [CardId::OutletsSameStoreGrowthBreakdown, CardId::OutletsSalesPerOutletBreakdown],
                Area::Menu => [CardId::MenuTop10ItemsShareBreakdown],
                default => [],
            }];
        }

        return array_values(array_filter($cards));
    }

    /** @return array<string, array<mixed>> */
    public function resolve(array $cards, DashboardFilters $filters): array
    {
        $measures = self::measureCards();
        $figures = [];

        foreach ($cards as $card) {
            $figures[$card->value] = match ($card) {
                CardId::OutletsSameStoreGrowthBreakdown => $this->outletGrowth->sameStoreByRegion(
                    $filters,
                    $this->salesMetrics->outletPerformance($filters)['outlets'],
                ),
                CardId::OutletsSalesPerOutletBreakdown => $this->outletGrowth->salesPerOutlet($filters)['byRegion'],
                CardId::MenuTop10ItemsShareBreakdown => $this->topItems($filters),
                default => $this->byDimension(...$measures[$card->value], filters: $filters),
            };
        }

        return $figures;
    }

    /**
     * A measure's rows on each of its page's tabs, keyed by dimension.
     *
     * @return array<string, list<mixed>>
     */
    private function byDimension(Area $area, SalesMeasure|OperationsMeasure|MenuMeasure|MemberMeasure|RewardMeasure $measure, DashboardFilters $filters): array
    {
        $rows = [];

        foreach ($measure->dimensions() as $dimension) {
            $rows[$dimension->value] = match (true) {
                $measure instanceof SalesMeasure => $this->sales->for($filters, $measure, $dimension),
                $measure instanceof OperationsMeasure => $this->operations->for($filters, $measure, $dimension),
                $measure instanceof MenuMeasure => $this->menu->for($filters, $measure, $dimension),
                $measure === MemberMeasure::MemberRetentionRate => $this->members->retention(MemberScope::of($filters), $dimension),
                $measure instanceof MemberMeasure => $this->members->for(MemberScope::of($filters), $measure, $dimension),
                $measure instanceof RewardMeasure => $this->reward($measure, MemberScope::of($filters), $dimension),
            };
        }

        return $rows;
    }

    /** A Rewards measure's rows, as its page reads them. */
    private function reward(RewardMeasure $measure, DashboardFilters $filters, BreakdownDimension $dimension): array
    {
        return match ($measure) {
            RewardMeasure::MemberSalesShare => $this->rewards->salesShare($filters, $dimension),
            RewardMeasure::MemberAovUplift => $this->rewards->uplift($filters, $dimension),
            RewardMeasure::RewardCost => $this->rewards->rewardCost($filters, $dimension),
            RewardMeasure::PointsOutstanding => $this->rewards->liability($filters),
        };
    }

    /**
     * Top 10 Items' Share's two tabs: the ten items, and each outlet's share
     * from them.
     *
     * @return array{items: array<mixed>, outlets: array<mixed>}
     */
    private function topItems(DashboardFilters $filters): array
    {
        $ledger = $this->menuLedger->for($filters);

        return [
            'items' => $ledger->topByUnits(TopItemsShare::COUNT),
            'outlets' => $this->topItemsShare->outlets($filters, $ledger),
        ];
    }

    /**
     * The measures with a breakdown card, by card id, in library order.
     *
     * @return array<string, array{0: Area, 1: SalesMeasure|OperationsMeasure|MenuMeasure|MemberMeasure|RewardMeasure}>
     */
    private static function measureCards(): array
    {
        $cards = [];

        foreach (AreaKpis::measures() as $area => $measures) {
            foreach ($measures as $measure) {
                $card = AreaKpis::card(Area::from($area), $measure, self::SUFFIX);

                if ($card !== null) {
                    $cards[$card->value] = [Area::from($area), $measure];
                }
            }
        }

        return $cards;
    }
}
