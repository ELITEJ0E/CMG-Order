<?php

namespace App\Services\Cards;

use App\Data\Cards\CardDefinitionData;
use App\Data\Cards\CardFilter;
use App\Data\Cards\CardId;
use App\Data\Cards\CardKind;
use App\Data\Shared\Coverage;
use Closure;

/**
 * The Add Cards library (card-registry.md): every card's definition, in the
 * prototype's library order, the ids renamed since a layout stored them, and
 * the standard board, today's My Dashboard.
 *
 * Titles are the ones our pages show; sizes are the prototype's, measured
 * after Done at 1440 (`hifi-tmp/protosize.mjs`); filters and coverage follow
 * the marts the card's service reads.
 */
final class CardRegistry
{
    /**
     * Ids renamed since a layout or the AI Engine could hold them, old to
     * new, applied when a layout is read (card-registry.md, Ids).
     *
     * @var array<string, string>
     */
    public const ALIASES = [];

    /**
     * My Dashboard for a user who hasn't customised it: 16 of the 48 cells.
     *
     * @var list<CardId>
     */
    public const STANDARD_BOARD = [
        CardId::TodayBrief,
        CardId::TodayLiveUpdates,
        CardId::SalesNetSales,
        CardId::SalesOrders,
        CardId::SalesAov,
        CardId::SalesGrossProfit,
        CardId::OutletsRanking,
        CardId::MenuMovers,
    ];

    /** The grid cells a layout may fill: twelve rows of four (HITL 51 a). */
    public const CELLS = 48;

    /** @var array<string, CardDefinitionData>|null */
    private ?array $definitions = null;

    /**
     * Every card, keyed by id, in library order.
     *
     * @return array<string, CardDefinitionData>
     */
    public function all(): array
    {
        if ($this->definitions === null) {
            $this->definitions = [];

            foreach (self::library() as $definition) {
                $this->definitions[$definition->id->value] = $definition;
            }
        }

        return $this->definitions;
    }

    public function get(CardId $id): CardDefinitionData
    {
        return $this->all()[$id->value];
    }

    /**
     * The cards whose family is built, which Add Cards offers.
     *
     * @return array<string, CardDefinitionData>
     */
    public function available(): array
    {
        return array_filter($this->all(), fn (CardDefinitionData $card) => $card->available);
    }

    /**
     * The library Add Cards offers a Tenant: the available cards, without
     * the Members and Loyalty ones when its plan lacks the CDP (HITL 48 d).
     *
     * @return array<string, CardDefinitionData>
     */
    public function forPlan(bool $cdp): array
    {
        return array_filter($this->available(), fn (CardDefinitionData $card) => self::inPlan($card, $cdp));
    }

    /**
     * Whether a plan includes a card: the Members and Loyalty ones need the CDP. The one rule for Add Cards, saved
     * layouts and the AI data API (ADR-042), so the pages and the AI Engine can't differ on it.
     */
    public static function inPlan(CardDefinitionData $card, bool $cdp): bool
    {
        return $cdp || ! $card->area->needsCdp();
    }

    /** A stored id as it is now, through ALIASES; null when no card has it. */
    public function find(string $id): ?CardId
    {
        return CardId::tryFrom(self::ALIASES[$id] ?? $id);
    }

    /**
     * The cards listed under one subheading of Add Cards.
     *
     * @param  list<Closure(?string): CardDefinitionData>  $cards
     * @return list<CardDefinitionData>
     */
    private static function under(?string $section, array $cards): array
    {
        return array_map(fn (Closure $card) => $card($section), $cards);
    }

    /**
     * A card, waiting for the subheading `under()` lists it under.
     *
     * @param  list<CardFilter>  $filters
     * @param  int|null  $rows  null for the kind's own: one for a KPI or Today card, two for a chart or table
     * @return Closure(?string): CardDefinitionData
     */
    private static function card(
        CardId $id,
        CardKind $kind,
        string $title,
        array $filters,
        Coverage $coverage = Coverage::LastSync,
        ?string $tooltip = null,
        bool $wide = false,
        ?int $rows = null,
    ): Closure {
        return fn (?string $section) => new CardDefinitionData(
            id: $id,
            kind: $kind,
            title: $title,
            tooltip: $tooltip,
            area: $id->area(),
            section: $section,
            wide: $wide,
            rows: $rows ?? match ($kind) {
                CardKind::Kpi, CardKind::Today => 1,
                CardKind::Chart, CardKind::Table => 2,
            },
            filters: $filters,
            coverage: $coverage,
            available: CardAdapters::for($id) !== null,
        );
    }

    /**
     * The library, 102 cards: 2 Today, 26 KPI cards, 35 charts, 39 tables,
     * under the prototype's subheadings (`under()`), named as our pages are
     * (Food Cost, Avg Selling Price).
     *
     * Filters: the sales, menu, order-time and cancellation marts have every
     * dimension; payment methods and the Members marts the outlet only;
     * points outstanding is held by tier, for the Tenant. The menu cards
     * follow the item chip (HITL 46 a). Members and Rewards read Closed Days
     * only, to the Watermark.
     *
     * @return list<CardDefinitionData>
     */
    private static function library(): array
    {
        $all = [CardFilter::Period, CardFilter::Outlets, CardFilter::Channels, CardFilter::OrderTypes];
        $menu = [...$all, CardFilter::Item];
        $byOutlet = [CardFilter::Period, CardFilter::Outlets];
        $period = [CardFilter::Period];
        $closed = Coverage::Watermark;

        return [
            ...self::under(null, [
                self::card(CardId::TodayBrief, CardKind::Today, 'Today\'s Brief', []),
                self::card(CardId::TodayLiveUpdates, CardKind::Today, 'Live Updates', [CardFilter::Outlets, CardFilter::Channels]),
                self::card(CardId::SalesNetSales, CardKind::Kpi, 'Net Sales', $all, tooltip: 'Sales after discounts, before tax and service charge.'),
                self::card(CardId::SalesGrossProfit, CardKind::Kpi, 'Gross Profit', $all, tooltip: 'Item sales less the recipe cost of the items sold.'),
                self::card(CardId::SalesOrders, CardKind::Kpi, 'Orders', $all, tooltip: 'Completed orders in the period.'),
                self::card(CardId::SalesAov, CardKind::Kpi, 'Average Order Value', $all, tooltip: 'Net sales divided by orders.'),
                self::card(CardId::SalesChannelMix, CardKind::Chart, 'Channel Mix', $all),
                self::card(CardId::SalesOrderTypeMix, CardKind::Chart, 'Order Type Mix', $all, rows: 1),
                // Two rows: a day's four or five dayparts never fit in one.
                self::card(CardId::SalesDaypartMix, CardKind::Chart, 'Daypart Mix', $all),
                self::card(CardId::SalesPaymentMethodMix, CardKind::Chart, 'Payment Method Mix', $byOutlet, rows: 1),
            ]),
            ...self::under('Net Sales', [
                self::card(CardId::SalesNetSalesTrend, CardKind::Chart, 'Net Sales Trend', $all),
                self::card(CardId::SalesNetSalesBreakdown, CardKind::Table, 'Net Sales Breakdown', $all),
            ]),
            ...self::under('Gross Profit', [
                self::card(CardId::SalesGrossProfitTrend, CardKind::Chart, 'Gross Profit Trend', $all),
                self::card(CardId::SalesGrossProfitBreakdown, CardKind::Table, 'Gross Profit Breakdown', $all),
            ]),
            ...self::under('Orders', [
                self::card(CardId::SalesOrdersTrend, CardKind::Chart, 'Orders Trend', $all),
                self::card(CardId::SalesOrdersBreakdown, CardKind::Table, 'Orders Breakdown', $all),
            ]),
            ...self::under('Average Order Value', [
                self::card(CardId::SalesAovTrend, CardKind::Chart, 'Average Order Value Trend', $all),
                self::card(CardId::SalesAovBreakdown, CardKind::Table, 'Average Order Value Breakdown', $all),
            ]),
            ...self::under('Channels', [
                self::card(CardId::SalesChannels, CardKind::Table, 'Channels', $all, wide: true),
                self::card(CardId::SalesChannelsShareOverTime, CardKind::Chart, 'Channel Share Over Time', $all),
                self::card(CardId::SalesChannelsByOutlet, CardKind::Table, 'Channel by Outlet', $all, wide: true),
            ]),
            ...self::under('Order Types', [
                self::card(CardId::SalesOrderTypes, CardKind::Table, 'Order Types', $all, wide: true, rows: 1),
                self::card(CardId::SalesOrderTypesShareOverTime, CardKind::Chart, 'Order Type Share Over Time', $all),
                self::card(CardId::SalesOrderTypesByOutlet, CardKind::Table, 'Order Type by Outlet', $all, wide: true),
            ]),
            ...self::under('Dayparts', [
                self::card(CardId::SalesDayparts, CardKind::Table, 'Dayparts', $all, wide: true, rows: 1),
                self::card(CardId::SalesDaypartsShareOverTime, CardKind::Chart, 'Daypart Share Over Time', $all),
                self::card(CardId::SalesDaypartsByOutlet, CardKind::Table, 'Daypart by Outlet', $all, wide: true),
            ]),
            ...self::under('Payment Methods', [
                self::card(CardId::SalesPaymentMethods, CardKind::Table, 'Payment Methods', $byOutlet, wide: true, rows: 1),
                self::card(CardId::SalesPaymentMethodsShareOverTime, CardKind::Chart, 'Payment Method Share Over Time', $byOutlet),
                self::card(CardId::SalesPaymentMethodsByOutlet, CardKind::Table, 'Payment Method by Outlet', $byOutlet, wide: true),
            ]),
            ...self::under('Performance', [
                self::card(CardId::OperationsPrepTime, CardKind::Kpi, 'Average Order Prep Time', $all, tooltip: 'Average time from order to ready.'),
                self::card(CardId::OperationsServeTime, CardKind::Kpi, 'Average Order Serve Time', $all, tooltip: 'Average time from ready to served.'),
                self::card(CardId::OperationsDeliveryTime, CardKind::Kpi, 'Average Delivery Time', $all, tooltip: 'Average time from order to delivered, for delivery orders.'),
                self::card(CardId::OperationsOutletsByTime, CardKind::Table, 'Outlets by Time', $all, tooltip: 'Every outlet in scope on the selected time, slowest first'),
            ]),
            ...self::under('Fulfilment', [
                self::card(CardId::OperationsFulfillmentRate, CardKind::Kpi, 'Order Fulfilment Rate', $all, tooltip: 'Orders completed, as a share of orders placed.'),
                self::card(CardId::OperationsCancellationRate, CardKind::Kpi, 'Cancellation Rate', $all, tooltip: 'Orders cancelled, as a share of orders placed.'),
                self::card(CardId::OperationsRefundRate, CardKind::Kpi, 'Refund Rate', $all, tooltip: 'Orders refunded, as a share of orders placed.'),
                self::card(CardId::OperationsOutletsByRate, CardKind::Table, 'Outlets by Rate', $all, tooltip: 'Every outlet in scope on the selected rate, worst first', wide: true),
            ]),
            ...self::under('Average Order Prep Time', [
                self::card(CardId::OperationsPrepTimeTrend, CardKind::Chart, 'Average Order Prep Time Trend', $all),
                self::card(CardId::OperationsPrepTimeBreakdown, CardKind::Table, 'Average Order Prep Time Breakdown', $all, wide: true),
            ]),
            ...self::under('Average Order Serve Time', [
                self::card(CardId::OperationsServeTimeTrend, CardKind::Chart, 'Average Order Serve Time Trend', $all),
                self::card(CardId::OperationsServeTimeBreakdown, CardKind::Table, 'Average Order Serve Time Breakdown', $all, wide: true),
            ]),
            ...self::under('Average Delivery Time', [
                self::card(CardId::OperationsDeliveryTimeTrend, CardKind::Chart, 'Average Delivery Time Trend', $all),
                self::card(CardId::OperationsDeliveryTimeBreakdown, CardKind::Table, 'Average Delivery Time Breakdown', $all, wide: true),
            ]),
            ...self::under('Order Fulfilment Rate', [
                self::card(CardId::OperationsFulfillmentRateTrend, CardKind::Chart, 'Order Fulfilment Rate Trend', $all),
                self::card(CardId::OperationsFulfillmentRateBreakdown, CardKind::Table, 'Order Fulfilment Rate Breakdown', $all, wide: true),
            ]),
            ...self::under('Cancellation Rate', [
                self::card(CardId::OperationsCancellationRateTrend, CardKind::Chart, 'Cancellation Rate Trend', $all),
                self::card(CardId::OperationsCancellationRateBreakdown, CardKind::Table, 'Cancellation Rate Breakdown', $all, wide: true),
            ]),
            ...self::under('Refund Rate', [
                self::card(CardId::OperationsRefundRateTrend, CardKind::Chart, 'Refund Rate Trend', $all),
                self::card(CardId::OperationsRefundRateBreakdown, CardKind::Table, 'Refund Rate Breakdown', $all, wide: true),
            ]),
            ...self::under('Growth', [
                self::card(CardId::OutletsSameStoreGrowth, CardKind::Kpi, 'Same-Store Growth', $all, tooltip: 'Net sales change for outlets open a full year, against the same period last year.'),
                self::card(CardId::OutletsSalesPerOutlet, CardKind::Kpi, 'Sales per Outlet', $all, tooltip: 'Net sales divided by the outlets that sold.'),
                self::card(CardId::OutletsNewOutletPerformance, CardKind::Kpi, 'New Outlet Performance', $all, tooltip: 'Outlets opened in the 12 months to the end of the period, and their net sales a week against the median mature outlet.'),
                self::card(CardId::OutletsRanking, CardKind::Chart, 'Outlet Ranking', $all),
            ]),
            ...self::under('All Outlets', [
                self::card(CardId::OutletsAll, CardKind::Table, 'All Outlets', $all),
            ]),
            ...self::under('Same-Store Growth', [
                self::card(CardId::OutletsSameStoreGrowthTrend, CardKind::Chart, 'Same-Store Growth Trend', $all),
                self::card(CardId::OutletsSameStoreGrowthBreakdown, CardKind::Table, 'Same-Store Growth Breakdown', $all),
            ]),
            ...self::under('Sales per Outlet', [
                self::card(CardId::OutletsSalesPerOutletTrend, CardKind::Chart, 'Sales per Outlet Trend', $all),
                self::card(CardId::OutletsSalesPerOutletBreakdown, CardKind::Table, 'Sales per Outlet Breakdown', $all),
            ]),
            ...self::under('New Outlet Performance', [
                self::card(CardId::OutletsSalesSinceOpening, CardKind::Chart, 'Sales Since Opening', $all),
                self::card(CardId::OutletsNewOutlets, CardKind::Table, 'New Outlets', $all, wide: true, rows: 1),
            ]),
            ...self::under('Margin', [
                self::card(CardId::MenuFoodCost, CardKind::Kpi, 'Food Cost', $menu, tooltip: 'Recipe cost as a share of item sales.'),
                self::card(CardId::MenuAverageSellingPrice, CardKind::Kpi, 'Avg Selling Price', $menu, tooltip: 'Item sales divided by units sold.'),
                self::card(CardId::MenuEngineering, CardKind::Chart, 'Menu Engineering', $menu, tooltip: 'Popular: a share of units of at least 70% of an equal share. Profitable: gross profit per unit at least the average. Stars are both, Plowhorses popular only, Puzzles profitable only, Dogs neither.', wide: true),
            ]),
            ...self::under('Popularity', [
                self::card(CardId::MenuUnitsSold, CardKind::Kpi, 'Units Sold', $menu, tooltip: 'Menu items sold, add-ons included, merchandise left out.'),
                self::card(CardId::MenuTop10ItemsShare, CardKind::Kpi, 'Top 10 Items\' Share', $menu, tooltip: 'The top 10 items\' share of units sold; high means a few items carry the menu.'),
                self::card(CardId::MenuItemsWithNoSales, CardKind::Kpi, 'Items with No Sales', $menu),
                self::card(CardId::MenuMovers, CardKind::Table, 'Movers', $menu, tooltip: 'Items gaining or losing share of units against the menu trend'),
            ]),
            ...self::under('All Items', [
                self::card(CardId::MenuItems, CardKind::Table, 'Items', $menu),
            ]),
            ...self::under('Food Cost', [
                self::card(CardId::MenuFoodCostTrend, CardKind::Chart, 'Food Cost Trend', $menu),
                self::card(CardId::MenuFoodCostBreakdown, CardKind::Table, 'Food Cost Breakdown', $menu),
            ]),
            ...self::under('Avg Selling Price', [
                self::card(CardId::MenuAverageSellingPriceTrend, CardKind::Chart, 'Avg Selling Price Trend', $menu),
                self::card(CardId::MenuAverageSellingPriceBreakdown, CardKind::Table, 'Avg Selling Price Breakdown', $menu, wide: true),
            ]),
            ...self::under('Units Sold', [
                self::card(CardId::MenuUnitsSoldTrend, CardKind::Chart, 'Units Sold Trend', $menu),
            ]),
            ...self::under('Top 10 Items\' Share', [
                self::card(CardId::MenuTop10ItemsShareTrend, CardKind::Chart, 'Top 10 Items\' Share Trend', $menu),
                self::card(CardId::MenuTop10ItemsShareBreakdown, CardKind::Table, 'Top 10 Items\' Share Breakdown', $menu, wide: true),
            ]),
            ...self::under('Items with No Sales', [
                self::card(CardId::MenuItemsWithNoSalesList, CardKind::Table, 'Item List', $menu, rows: 1),
            ]),
            ...self::under('Members', [
                self::card(CardId::MembersActiveMembers, CardKind::Kpi, 'Active Members', $byOutlet, $closed, tooltip: 'Members within twice their usual gap between orders, the customer data platform\'s Active band.'),
                self::card(CardId::MembersNewMembers, CardKind::Kpi, 'New Members', $byOutlet, $closed, tooltip: 'Members who joined in the period.'),
                self::card(CardId::MembersMemberRetentionRate, CardKind::Kpi, 'Member Retention Rate', $byOutlet, $closed, tooltip: 'Members active a year ago who are still active today.'),
                self::card(CardId::MembersMembersAtRisk, CardKind::Kpi, 'Members at Risk', $byOutlet, $closed, tooltip: 'Members in the customer data platform\'s At Risk band, 3 to 4 times their usual gap between orders.'),
                self::card(CardId::MembersAcquisitionFunnel, CardKind::Chart, 'Acquisition Funnel', $byOutlet, $closed, tooltip: 'Conversion across five customer lifecycle stages'),
            ]),
            ...self::under('Active Members', [
                self::card(CardId::MembersActiveMembersTrend, CardKind::Chart, 'Active Members Trend', $byOutlet, $closed),
                self::card(CardId::MembersActiveMembersBreakdown, CardKind::Table, 'Active Members Breakdown', $byOutlet, $closed),
            ]),
            ...self::under('New Members', [
                self::card(CardId::MembersNewMembersTrend, CardKind::Chart, 'New Members Trend', $byOutlet, $closed),
                self::card(CardId::MembersNewMembersBreakdown, CardKind::Table, 'New Members Breakdown', $byOutlet, $closed),
            ]),
            ...self::under('Member Retention Rate', [
                self::card(CardId::MembersMemberRetentionRateTrend, CardKind::Chart, 'Member Retention Rate Trend', $byOutlet, $closed),
                self::card(CardId::MembersMemberRetentionRateBreakdown, CardKind::Table, 'Member Retention Rate Breakdown', $byOutlet, $closed, wide: true),
            ]),
            ...self::under('Members at Risk', [
                self::card(CardId::MembersRecencyDistribution, CardKind::Table, 'Recency Distribution', $byOutlet, $closed, wide: true, rows: 1),
            ]),
            ...self::under('Rewards', [
                self::card(CardId::RewardsMemberSalesShare, CardKind::Kpi, 'Member Sales Share', $byOutlet, $closed, tooltip: 'Members\' share of net sales.'),
                self::card(CardId::RewardsMemberVsNonMemberOrderValue, CardKind::Kpi, 'Member AOV Uplift', $byOutlet, $closed, tooltip: 'Members\' average order value against a non-member order, as an uplift; the trend line is monthly.'),
                self::card(CardId::RewardsRewardCost, CardKind::Kpi, 'Reward Cost', $byOutlet, $closed, tooltip: 'The value of points redeemed as a share of member net sales.'),
                self::card(CardId::RewardsPointsOutstanding, CardKind::Kpi, 'Points Outstanding', $period, $closed, tooltip: 'Unredeemed points at their value, with the points beside.'),
                self::card(CardId::RewardsMembersByTier, CardKind::Table, 'Members by Tier', $byOutlet, $closed, wide: true, rows: 1),
            ]),
            ...self::under('Member Sales Share', [
                self::card(CardId::RewardsMemberSalesShareTrend, CardKind::Chart, 'Member Sales Share Trend', $byOutlet, $closed),
                self::card(CardId::RewardsMemberSalesShareBreakdown, CardKind::Table, 'Member Sales Share Breakdown', $byOutlet, $closed, wide: true),
            ]),
            ...self::under('Member AOV Uplift', [
                self::card(CardId::RewardsMemberVsNonMemberOrderValueTrend, CardKind::Chart, 'Member AOV Uplift Trend', $byOutlet, $closed),
                self::card(CardId::RewardsMemberVsNonMemberOrderValueBreakdown, CardKind::Table, 'Member AOV Uplift Breakdown', $byOutlet, $closed, wide: true),
            ]),
            ...self::under('Reward Cost', [
                self::card(CardId::RewardsRewardCostTrend, CardKind::Chart, 'Reward Cost Trend', $byOutlet, $closed),
                self::card(CardId::RewardsRewardCostBreakdown, CardKind::Table, 'Reward Cost Breakdown', $byOutlet, $closed, wide: true),
            ]),
            ...self::under('Points Outstanding', [
                self::card(CardId::RewardsLiabilityAgainstMemberSales, CardKind::Chart, 'Liability Against Member Sales', $period, $closed),
                self::card(CardId::RewardsPointsOutstandingBreakdown, CardKind::Table, 'Points Outstanding Breakdown', $period, $closed, rows: 1),
            ]),
        ];
    }
}
