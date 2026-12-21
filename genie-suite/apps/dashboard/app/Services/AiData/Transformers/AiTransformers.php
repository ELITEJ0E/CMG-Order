<?php

namespace App\Services\AiData\Transformers;

use App\Data\Cards\HoursCardData;
use App\Data\Cards\KpiCardData;
use App\Data\Cards\MonthlyTrendCardData;
use App\Data\Cards\SameStoreTrendCardData;
use App\Data\Cards\TrendCardData;
use App\Data\Members\FunnelStageData;
use App\Data\Members\MemberNotesData;
use App\Data\Members\RecencyBandData;
use App\Data\Members\RetentionRowData;
use App\Data\Menu\MenuEngineeringData;
use App\Data\Menu\MenuEngineeringItemData;
use App\Data\Menu\MenuEngineeringPlacementData;
use App\Data\Menu\MenuEngineeringThresholdData;
use App\Data\Menu\MenuLedgerRowData;
use App\Data\Menu\MenuMoverRowData;
use App\Data\Menu\TopItemRowData;
use App\Data\Menu\TopItemsOutletRowData;
use App\Data\Operations\HourFigureData;
use App\Data\Outlets\NewOutletRowData;
use App\Data\Outlets\NewOutletsSummaryData;
use App\Data\Outlets\OutletGroupRowData;
use App\Data\Outlets\OutletOperationsRowData;
use App\Data\Outlets\OutletRankEntryData;
use App\Data\Outlets\OutletRankingData;
use App\Data\Outlets\OutletSalesRowData;
use App\Data\Rewards\LiabilityRowData;
use App\Data\Rewards\MonthPointData;
use App\Data\Rewards\RewardCostRowData;
use App\Data\Rewards\RewardNotesData;
use App\Data\Rewards\SalesShareRowData;
use App\Data\Rewards\TierRowData;
use App\Data\Rewards\UpliftRowData;
use App\Data\Sales\LiveTradingData;
use App\Data\Sales\MixRowData;
use App\Data\Sales\MixSegmentRowData;
use App\Data\Sales\MixSharePointData;
use App\Data\Sales\MixSpreadRowData;
use App\Data\Shared\MeasureBreakdownRowData;
use App\Data\Shared\MetricData;
use App\Services\AiData\EntityKind;
use App\Services\AiData\Shapes\Shape;
use LogicException;
use Spatie\LaravelData\Data;

/**
 * Every Data class a card returns to the AI Engine, with its AI transformer:
 * what of it the AI Engine reads (ADR-042, plan B). A card whose Data class
 * isn't here can't be served; the completeness test names it.
 *
 * Left out on purpose: MetricData's `context`, free text that can hold an
 * outlet's name ("the outlet with the slowest prep time"); the breakdown
 * cards carry the same figure by outlet token.
 */
final class AiTransformers
{
    /** @var array<class-string<Data>, AiTransformer>|null */
    private static ?array $all = null;

    /** @return array<class-string<Data>, AiTransformer> */
    public static function all(): array
    {
        if (self::$all === null) {
            self::$all = [];

            foreach (self::define() as $transformer) {
                self::$all[$transformer->class] = $transformer;
            }
        }

        return self::$all;
    }

    /** @param class-string<Data> $class */
    public static function for(string $class): AiTransformer
    {
        return self::all()[$class] ?? throw new LogicException("No AI transformer for {$class}.");
    }

    /** @return list<AiTransformer> */
    private static function define(): array
    {
        return [
            // The figures every card is built from.
            AiTransformer::of(MetricData::class)
                ->fields(['value', 'previous', 'interval'])
                ->series(['series', 'previousSeries' => Shape::list(Shape::nullable(Shape::number()))]),
            AiTransformer::of(KpiCardData::class)->fields([
                'metric',
                'notes' => Shape::nullable(Shape::oneOf(Shape::data(MemberNotesData::class), Shape::data(RewardNotesData::class))),
            ]),
            AiTransformer::of(MemberNotesData::class)->fields(['activeSharePct']),
            AiTransformer::of(RewardNotesData::class)->fields(['pointsOutstanding']),
            AiTransformer::of(TrendCardData::class)->fields(['metric', 'compare']),
            AiTransformer::of(HoursCardData::class)->fields(['metric', 'byHour', 'byWeekdayHour']),
            AiTransformer::of(HourFigureData::class)->fields(['weekday', 'hour', 'value', 'orders']),
            AiTransformer::of(MonthlyTrendCardData::class)->fields(['metric', 'months']),
            AiTransformer::of(MonthPointData::class)->fields(['month', 'value']),
            AiTransformer::of(SameStoreTrendCardData::class)->fields(['metric', 'net', 'outletsCounted', 'outletsSelling']),

            // Breakdown rows: an outlet, an item, or a channel, order type,
            // category, tier, as the card's tab says.
            AiTransformer::of(MeasureBreakdownRowData::class)->keyed()
                ->fields(['value', 'previous', 'changePct', 'sharePct', 'marginPct', 'priceEffect', 'mixEffect']),
            AiTransformer::of(RetentionRowData::class)->keyed()
                ->fields(['membersYearAgo', 'stillActive', 'ratePct', 'previousRatePct']),
            AiTransformer::of(SalesShareRowData::class)->keyed()
                ->fields(['memberNetSales', 'sharePct', 'ratePct', 'previousRatePct']),
            AiTransformer::of(UpliftRowData::class)->keyed()
                ->fields(['memberOrderValue', 'nonMemberOrderValue', 'upliftPct', 'previousUpliftPct', 'memberNetSales']),
            AiTransformer::of(RewardCostRowData::class)->keyed()
                ->fields(['pointsRedeemed', 'rewardValue', 'memberNetSales', 'costPct', 'previousCostPct']),
            AiTransformer::of(LiabilityRowData::class)->keyed()
                ->fields(['value', 'sharePct', 'points', 'previousValue']),
            AiTransformer::of(OutletGroupRowData::class)->keyed()
                ->fields(['outletCount', 'current', 'previous', 'changePct']),

            // Sales mixes.
            AiTransformer::of(MixRowData::class)->keyed(name: 'label')
                ->fields(['netSales', 'sharePct', 'changePct']),
            AiTransformer::of(MixSegmentRowData::class)->keyed()->fields([
                'netSales', 'previousNetSales', 'changePct', 'sharePct', 'previousSharePct',
                'orders', 'aov', 'grossProfit', 'grossMarginPct', 'top', 'sharePoints',
            ]),
            AiTransformer::of(MixSharePointData::class)->fields(['start', 'end', 'sharePct']),
            AiTransformer::of(MixSpreadRowData::class)->keyed()->fields(['netSales', 'shares']),

            // Outlets.
            AiTransformer::of(OutletRankingData::class)->fields(['count', 'top', 'bottom']),
            AiTransformer::of(OutletRankEntryData::class)->entity(EntityKind::Outlet, 'id')->fields(['value']),
            AiTransformer::of(OutletSalesRowData::class)->entity(EntityKind::Outlet, 'id')
                ->fields(['region', 'orders', 'netSales', 'grossProfit', 'grossMarginPct', 'changePct']),
            AiTransformer::of(OutletOperationsRowData::class)->entity(EntityKind::Outlet, 'id')->fields([
                'region', 'orders', 'placedOrders', 'prepTime', 'prepOrders', 'serveTime', 'serveOrders',
                'deliveryTime', 'deliveryOrders', 'fulfillmentRate', 'cancellationRate', 'refundRate', 'daysNotReported',
            ]),
            AiTransformer::of(NewOutletsSummaryData::class)->fields(['count', 'vsMaturePct']),
            AiTransformer::of(NewOutletRowData::class)->entity(EntityKind::Outlet, 'key')
                ->fields(['opened', 'weeksOpen', 'netSalesPerWeek', 'vsMaturePct', 'changePct', 'weekly']),
            AiTransformer::of(LiveTradingData::class)->fields([
                'day', 'throughHour', 'comparisonDay', 'todaySales', 'todayOrders', 'outletsInScope',
                'notReporting' => Shape::list(Shape::object(
                    ['outlet_token' => Shape::token(EntityKind::Outlet), 'last_reported_day' => Shape::nullable(Shape::string())],
                    ['outlet_token' => 'id'],
                )),
                'lastSyncAt',
            ]),

            // Menu.
            AiTransformer::of(MenuLedgerRowData::class)->keyed()->fields([
                'category', 'subcategory', 'itemType', 'itemCount', 'units', 'netSales', 'grossProfit', 'grossMarginPct',
                'unitSharePct', 'salesSharePct', 'profitSharePct', 'previousNetSales', 'previousGrossProfit',
                'changePct', 'grossProfitChangePct',
            ]),
            AiTransformer::of(MenuMoverRowData::class)->entity(EntityKind::Product, 'key')
                ->fields(['category', 'subcategory', 'units', 'unitSharePct', 'unitShareChangePts', 'unitsChangePct']),
            AiTransformer::of(TopItemRowData::class)->entity(EntityKind::Product, 'key')
                ->fields(['category', 'subcategory', 'rank', 'units', 'sharePct', 'previousRank']),
            AiTransformer::of(TopItemsOutletRowData::class)->entity(EntityKind::Outlet, 'key')
                ->fields(['topUnits', 'sharePct', 'previousSharePct']),
            AiTransformer::of(MenuEngineeringData::class)->fields(['items', 'menu', 'categories']),
            AiTransformer::of(MenuEngineeringItemData::class)->entity(EntityKind::Product, 'key')->fields([
                'category', 'subcategory', 'units', 'grossProfit', 'profitPerUnit', 'grossProfitChangePct', 'menu', 'inCategory',
            ]),
            AiTransformer::of(MenuEngineeringPlacementData::class)->fields(['unitSharePct', 'quadrant']),
            AiTransformer::of(MenuEngineeringThresholdData::class)->fields(['itemCount', 'unitSharePct', 'profitPerUnit']),

            // Members and Rewards.
            AiTransformer::of(FunnelStageData::class)->fields(['key', 'value', 'ratePct']),
            AiTransformer::of(RecencyBandData::class)->fields(['key', 'members', 'sharePct', 'usualMonthlySpend', 'changePct', 'trend']),
            AiTransformer::of(TierRowData::class)->keyed()
                ->fields(['members', 'baseSharePct', 'salesSharePct', 'rewardCost', 'rewardCostPct']),
        ];
    }
}
