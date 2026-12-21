<?php

namespace App\Data\Cards;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A card in the Add Cards library, by content (card-registry.md, Ids):
 * `{area}.{card}`, a measure's trend `{area}.{measure}.trend`, its breakdown
 * `{area}.{measure}.breakdown`. Stable: a stored layout and the AI Engine hold
 * these, so a rename goes through CardRegistry::ALIASES, never a new value.
 */
#[TypeScript(location: ['Cards'])]
enum CardId: string
{
    case TodayBrief = 'today.brief';
    case TodayLiveUpdates = 'today.live-updates';

    case SalesNetSales = 'sales.net-sales';
    case SalesGrossProfit = 'sales.gross-profit';
    case SalesOrders = 'sales.orders';
    case SalesAov = 'sales.aov';
    case SalesChannelMix = 'sales.channel-mix';
    case SalesOrderTypeMix = 'sales.order-type-mix';
    case SalesDaypartMix = 'sales.daypart-mix';
    case SalesPaymentMethodMix = 'sales.payment-method-mix';
    case SalesNetSalesTrend = 'sales.net-sales.trend';
    case SalesNetSalesBreakdown = 'sales.net-sales.breakdown';
    case SalesGrossProfitTrend = 'sales.gross-profit.trend';
    case SalesGrossProfitBreakdown = 'sales.gross-profit.breakdown';
    case SalesOrdersTrend = 'sales.orders.trend';
    case SalesOrdersBreakdown = 'sales.orders.breakdown';
    case SalesAovTrend = 'sales.aov.trend';
    case SalesAovBreakdown = 'sales.aov.breakdown';
    case SalesChannels = 'sales.channels';
    case SalesChannelsShareOverTime = 'sales.channels.share-over-time';
    case SalesChannelsByOutlet = 'sales.channels.by-outlet';
    case SalesOrderTypes = 'sales.order-types';
    case SalesOrderTypesShareOverTime = 'sales.order-types.share-over-time';
    case SalesOrderTypesByOutlet = 'sales.order-types.by-outlet';
    case SalesDayparts = 'sales.dayparts';
    case SalesDaypartsShareOverTime = 'sales.dayparts.share-over-time';
    case SalesDaypartsByOutlet = 'sales.dayparts.by-outlet';
    case SalesPaymentMethods = 'sales.payment-methods';
    case SalesPaymentMethodsShareOverTime = 'sales.payment-methods.share-over-time';
    case SalesPaymentMethodsByOutlet = 'sales.payment-methods.by-outlet';

    case OperationsPrepTime = 'operations.prep-time';
    case OperationsServeTime = 'operations.serve-time';
    case OperationsDeliveryTime = 'operations.delivery-time';
    case OperationsOutletsByTime = 'operations.outlets-by-time';
    case OperationsFulfillmentRate = 'operations.fulfillment-rate';
    case OperationsCancellationRate = 'operations.cancellation-rate';
    case OperationsRefundRate = 'operations.refund-rate';
    case OperationsOutletsByRate = 'operations.outlets-by-rate';
    case OperationsPrepTimeTrend = 'operations.prep-time.trend';
    case OperationsPrepTimeBreakdown = 'operations.prep-time.breakdown';
    case OperationsServeTimeTrend = 'operations.serve-time.trend';
    case OperationsServeTimeBreakdown = 'operations.serve-time.breakdown';
    case OperationsDeliveryTimeTrend = 'operations.delivery-time.trend';
    case OperationsDeliveryTimeBreakdown = 'operations.delivery-time.breakdown';
    case OperationsFulfillmentRateTrend = 'operations.fulfillment-rate.trend';
    case OperationsFulfillmentRateBreakdown = 'operations.fulfillment-rate.breakdown';
    case OperationsCancellationRateTrend = 'operations.cancellation-rate.trend';
    case OperationsCancellationRateBreakdown = 'operations.cancellation-rate.breakdown';
    case OperationsRefundRateTrend = 'operations.refund-rate.trend';
    case OperationsRefundRateBreakdown = 'operations.refund-rate.breakdown';

    case OutletsSameStoreGrowth = 'outlets.same-store-growth';
    case OutletsSalesPerOutlet = 'outlets.sales-per-outlet';
    case OutletsNewOutletPerformance = 'outlets.new-outlet-performance';
    case OutletsRanking = 'outlets.ranking';
    case OutletsAll = 'outlets.all';
    case OutletsSameStoreGrowthTrend = 'outlets.same-store-growth.trend';
    case OutletsSameStoreGrowthBreakdown = 'outlets.same-store-growth.breakdown';
    case OutletsSalesPerOutletTrend = 'outlets.sales-per-outlet.trend';
    case OutletsSalesPerOutletBreakdown = 'outlets.sales-per-outlet.breakdown';
    case OutletsSalesSinceOpening = 'outlets.sales-since-opening';
    case OutletsNewOutlets = 'outlets.new-outlets';

    case MenuFoodCost = 'menu.food-cost';
    case MenuAverageSellingPrice = 'menu.average-selling-price';
    case MenuEngineering = 'menu.engineering';
    case MenuUnitsSold = 'menu.units-sold';
    case MenuTop10ItemsShare = 'menu.top-10-items-share';
    case MenuItemsWithNoSales = 'menu.items-with-no-sales';
    case MenuMovers = 'menu.movers';
    case MenuItems = 'menu.items';
    case MenuFoodCostTrend = 'menu.food-cost.trend';
    case MenuFoodCostBreakdown = 'menu.food-cost.breakdown';
    case MenuAverageSellingPriceTrend = 'menu.average-selling-price.trend';
    case MenuAverageSellingPriceBreakdown = 'menu.average-selling-price.breakdown';
    case MenuUnitsSoldTrend = 'menu.units-sold.trend';
    case MenuTop10ItemsShareTrend = 'menu.top-10-items-share.trend';
    case MenuTop10ItemsShareBreakdown = 'menu.top-10-items-share.breakdown';
    case MenuItemsWithNoSalesList = 'menu.items-with-no-sales.list';

    case MembersActiveMembers = 'members.active-members';
    case MembersNewMembers = 'members.new-members';
    case MembersMemberRetentionRate = 'members.member-retention-rate';
    case MembersMembersAtRisk = 'members.members-at-risk';
    case MembersAcquisitionFunnel = 'members.acquisition-funnel';
    case MembersActiveMembersTrend = 'members.active-members.trend';
    case MembersActiveMembersBreakdown = 'members.active-members.breakdown';
    case MembersNewMembersTrend = 'members.new-members.trend';
    case MembersNewMembersBreakdown = 'members.new-members.breakdown';
    case MembersMemberRetentionRateTrend = 'members.member-retention-rate.trend';
    case MembersMemberRetentionRateBreakdown = 'members.member-retention-rate.breakdown';
    case MembersRecencyDistribution = 'members.recency-distribution';

    case RewardsMemberSalesShare = 'rewards.member-sales-share';
    case RewardsMemberVsNonMemberOrderValue = 'rewards.member-vs-non-member-order-value';
    case RewardsRewardCost = 'rewards.reward-cost';
    case RewardsPointsOutstanding = 'rewards.points-outstanding';
    case RewardsMembersByTier = 'rewards.members-by-tier';
    case RewardsMemberSalesShareTrend = 'rewards.member-sales-share.trend';
    case RewardsMemberSalesShareBreakdown = 'rewards.member-sales-share.breakdown';
    case RewardsMemberVsNonMemberOrderValueTrend = 'rewards.member-vs-non-member-order-value.trend';
    case RewardsMemberVsNonMemberOrderValueBreakdown = 'rewards.member-vs-non-member-order-value.breakdown';
    case RewardsRewardCostTrend = 'rewards.reward-cost.trend';
    case RewardsRewardCostBreakdown = 'rewards.reward-cost.breakdown';
    case RewardsLiabilityAgainstMemberSales = 'rewards.liability-against-member-sales';
    case RewardsPointsOutstandingBreakdown = 'rewards.points-outstanding.breakdown';

    /** The library group the card sits in, which also carries the entitlement. */
    public function area(): Area
    {
        return Area::from(strstr($this->value, '.', true));
    }
}
