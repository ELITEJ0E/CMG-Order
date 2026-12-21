<?php

namespace App\Services\AiData\Cards;

use App\Data\Cards\Area;
use App\Data\Cards\CardId;
use App\Data\Cards\HoursCardData;
use App\Data\Cards\KpiCardData;
use App\Data\Cards\MonthlyTrendCardData;
use App\Data\Cards\SameStoreTrendCardData;
use App\Data\Cards\TrendCardData;
use App\Data\Members\FunnelStageData;
use App\Data\Members\RecencyBandData;
use App\Data\Members\RetentionRowData;
use App\Data\Menu\MenuEngineeringData;
use App\Data\Menu\MenuLedgerRowData;
use App\Data\Menu\MenuMoverRowData;
use App\Data\Menu\MenuQuadrant;
use App\Data\Menu\TopItemRowData;
use App\Data\Menu\TopItemsOutletRowData;
use App\Data\Outlets\NewOutletRowData;
use App\Data\Outlets\NewOutletsSummaryData;
use App\Data\Outlets\OutletGroupRowData;
use App\Data\Outlets\OutletOperationsRowData;
use App\Data\Outlets\OutletRankingData;
use App\Data\Outlets\OutletSalesRowData;
use App\Data\Rewards\LiabilityRowData;
use App\Data\Rewards\RewardCostRowData;
use App\Data\Rewards\SalesShareRowData;
use App\Data\Rewards\TierRowData;
use App\Data\Rewards\UpliftRowData;
use App\Data\Sales\LiveTradingData;
use App\Data\Sales\MixRowData;
use App\Data\Sales\MixSegmentRowData;
use App\Data\Sales\MixSpreadRowData;
use App\Data\Shared\MeasureBreakdownRowData;
use App\Services\AiData\EntityKind;
use App\Services\AiData\Shapes\Shape;
use App\Services\Breakdown\BreakdownDimension;
use App\Services\Cards\AreaKpis;
use App\Services\Cards\CardRegistry;
use App\Services\Members\MemberMeasure;
use App\Services\Menu\MenuMeasure;
use App\Services\Operations\OperationsMeasure;
use App\Services\Rewards\RewardMeasure;
use App\Services\Sales\SalesMeasure;
use App\Services\Sales\SalesMixLens;

/**
 * What each card's figures are, as the AI Engine reads them: the Shape of
 * what its adapter returns (CardAdapters), over the same measures and
 * lenses, so a measure added to an area is a card here with no API code.
 * The contract test holds every card's body to the Shape declared here.
 *
 * Today's Brief is not served: it is free text the AI Engine wrote, with
 * the real names already in it, not data to read back.
 */
final class CardShapes
{
    /** @var array<string, Shape>|null */
    private static ?array $shapes = null;

    public function __construct(private readonly CardRegistry $registry) {}

    /** The card's Shape; null for a card the AI Engine isn't served. */
    public function for(CardId $card): ?Shape
    {
        return $this->all()[$card->value] ?? null;
    }

    /**
     * The cards the AI Engine is served, in library order: every available
     * card but Today's Brief.
     *
     * @return list<CardId>
     */
    public function cards(): array
    {
        $cards = [];

        foreach ($this->registry->available() as $definition) {
            if ($this->for($definition->id) !== null) {
                $cards[] = $definition->id;
            }
        }

        return $cards;
    }

    /** @return array<string, Shape> */
    private function all(): array
    {
        return self::$shapes ??= [
            CardId::TodayLiveUpdates->value => Shape::data(LiveTradingData::class),
            ...self::measureCards(),
            ...self::mixCards(),
            ...self::otherCards(),
        ];
    }

    /**
     * Each measure's KPI, trend and breakdown cards (KpiCards, TrendCards,
     * BreakdownCards).
     *
     * @return array<string, Shape>
     */
    private static function measureCards(): array
    {
        $shapes = [];

        foreach (AreaKpis::measures() as $area => $measures) {
            $area = Area::from($area);

            foreach ($measures as $measure) {
                if ($card = AreaKpis::card($area, $measure)) {
                    $shapes[$card->value] = Shape::data(KpiCardData::class);
                }

                if ($card = AreaKpis::card($area, $measure, '.trend')) {
                    $shapes[$card->value] = Shape::data(match (true) {
                        $measure instanceof OperationsMeasure && $measure->lifecycleColumn() !== null => HoursCardData::class,
                        $measure === RewardMeasure::MemberAovUplift => MonthlyTrendCardData::class,
                        default => TrendCardData::class,
                    });
                }

                if ($card = AreaKpis::card($area, $measure, '.breakdown')) {
                    $shapes[$card->value] = self::breakdown($measure);
                }
            }
        }

        return $shapes;
    }

    /**
     * A measure's rows on each of its page's tabs, keyed by dimension; the
     * Outlets tab's rows are outlets, the Items tab's products.
     */
    private static function breakdown(SalesMeasure|OperationsMeasure|MenuMeasure|MemberMeasure|RewardMeasure $measure): Shape
    {
        $row = match (true) {
            $measure === MemberMeasure::MemberRetentionRate => RetentionRowData::class,
            $measure === RewardMeasure::MemberSalesShare => SalesShareRowData::class,
            $measure === RewardMeasure::MemberAovUplift => UpliftRowData::class,
            $measure === RewardMeasure::RewardCost => RewardCostRowData::class,
            $measure === RewardMeasure::PointsOutstanding => LiabilityRowData::class,
            default => MeasureBreakdownRowData::class,
        };

        $tabs = $sources = [];

        foreach ($measure->dimensions() as $dimension) {
            $tab = str_replace('-', '_', $dimension->value);
            $tabs[$tab] = Shape::rows(Shape::data($row, self::entityOf($dimension)));
            $sources[$tab] = $dimension->value;
        }

        return Shape::object($tabs, $sources);
    }

    /**
     * Each lens's mix on Sales and its page's three panels (MixCards).
     *
     * @return array<string, Shape>
     */
    private static function mixCards(): array
    {
        $shapes = [];
        $segments = Shape::rows(Shape::data(MixSegmentRowData::class));

        foreach (SalesMixLens::cases() as $lens) {
            $shapes["sales.{$lens->value}-mix"] = Shape::list(Shape::data(MixRowData::class));
            $shapes["sales.{$lens->path()}"] = $segments;
            $shapes["sales.{$lens->path()}.share-over-time"] = $segments;
            $shapes["sales.{$lens->path()}.by-outlet"] = Shape::object([
                'segments' => Shape::list(Shape::data(MixSegmentRowData::class)),
                'by_outlet' => Shape::rows(Shape::data(MixSpreadRowData::class, EntityKind::Outlet)),
                'by_region' => Shape::rows(Shape::data(MixSpreadRowData::class)),
            ]);
        }

        return $shapes;
    }

    /**
     * The cards over their own services: the Growth cards, the tables, the
     * one-offs, Outlet Ranking and Movers.
     *
     * @return array<string, Shape>
     */
    private static function otherCards(): array
    {
        $outletOperations = Shape::rows(Shape::data(OutletOperationsRowData::class));
        $newOutlets = Shape::rows(Shape::data(NewOutletRowData::class));
        $byRegion = Shape::rows(Shape::data(OutletGroupRowData::class));
        $ledger = fn (?EntityKind $entity) => Shape::rows(Shape::data(MenuLedgerRowData::class, $entity));

        return [
            CardId::OutletsSameStoreGrowth->value => Shape::data(KpiCardData::class),
            CardId::OutletsSalesPerOutlet->value => Shape::data(KpiCardData::class),
            CardId::OutletsNewOutletPerformance->value => Shape::data(NewOutletsSummaryData::class),
            CardId::MenuTop10ItemsShare->value => Shape::data(KpiCardData::class),

            CardId::OutletsSameStoreGrowthTrend->value => Shape::data(SameStoreTrendCardData::class),
            CardId::OutletsSalesPerOutletTrend->value => Shape::data(TrendCardData::class),
            CardId::MenuTop10ItemsShareTrend->value => Shape::data(TrendCardData::class),
            CardId::RewardsLiabilityAgainstMemberSales->value => Shape::data(MonthlyTrendCardData::class),

            CardId::OutletsSameStoreGrowthBreakdown->value => $byRegion,
            CardId::OutletsSalesPerOutletBreakdown->value => $byRegion,
            CardId::MenuTop10ItemsShareBreakdown->value => Shape::object([
                'items' => Shape::rows(Shape::data(TopItemRowData::class)),
                'outlets' => Shape::rows(Shape::data(TopItemsOutletRowData::class)),
            ]),

            CardId::OperationsOutletsByTime->value => $outletOperations,
            CardId::OperationsOutletsByRate->value => $outletOperations,
            CardId::OutletsAll->value => Shape::object([
                'sales' => Shape::rows(Shape::data(OutletSalesRowData::class)),
                'operations' => $outletOperations,
            ]),
            CardId::OutletsNewOutlets->value => $newOutlets,
            CardId::MenuItems->value => Shape::object([
                'items' => $ledger(EntityKind::Product),
                'categories' => $ledger(null),
                'subcategories' => $ledger(null),
                'groups' => Shape::map(Shape::enum(MenuQuadrant::class), keys: EntityKind::Product),
            ]),
            CardId::MembersRecencyDistribution->value => Shape::list(Shape::data(RecencyBandData::class)),
            CardId::RewardsMembersByTier->value => Shape::list(Shape::data(TierRowData::class)),

            CardId::OutletsSalesSinceOpening->value => Shape::object([
                'outlets' => $newOutlets,
                'mature_count' => Shape::integer(),
                'mature_per_week' => Shape::nullable(Shape::number()),
            ]),
            CardId::MenuEngineering->value => Shape::data(MenuEngineeringData::class),
            CardId::MembersAcquisitionFunnel->value => Shape::list(Shape::data(FunnelStageData::class)),

            // OutletRanking's Rank By measures.
            CardId::OutletsRanking->value => Shape::object([
                'same_store_growth' => Shape::data(OutletRankingData::class),
                'net_sales_change' => Shape::data(OutletRankingData::class),
                'gross_margin' => Shape::data(OutletRankingData::class),
            ]),
            CardId::MenuMovers->value => Shape::object([
                'rising' => Shape::rows(Shape::data(MenuMoverRowData::class)),
                'falling' => Shape::rows(Shape::data(MenuMoverRowData::class)),
            ]),
        ];
    }

    private static function entityOf(BreakdownDimension $dimension): ?EntityKind
    {
        return match ($dimension) {
            BreakdownDimension::Outlet => EntityKind::Outlet,
            BreakdownDimension::Item => EntityKind::Product,
            default => null,
        };
    }
}
