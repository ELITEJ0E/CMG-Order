import { Coverage, MetricData } from '../Shared';
import { HourFigureData } from '../Operations';
import { MemberNotesData } from '../Members';
import { RewardNotesData, MonthPointData } from '../Rewards';
export type Area = 'today' | 'sales' | 'operations' | 'outlets' | 'menu' | 'members' | 'rewards';
export type CardDefinitionData = {
readonly id: CardId,
readonly kind: CardKind,
readonly title: string,
readonly tooltip: string | null,
readonly area: Area,
readonly section: string | null,
readonly wide: boolean,
readonly rows: number,
readonly filters: CardFilter[],
readonly coverage: Coverage,
readonly available: boolean,
};
export type CardFilter = 'period' | 'outlets' | 'channels' | 'orderTypes' | 'item';
export type CardId = 'today.brief' | 'today.live-updates' | 'sales.net-sales' | 'sales.gross-profit' | 'sales.orders' | 'sales.aov' | 'sales.channel-mix' | 'sales.order-type-mix' | 'sales.daypart-mix' | 'sales.payment-method-mix' | 'sales.net-sales.trend' | 'sales.net-sales.breakdown' | 'sales.gross-profit.trend' | 'sales.gross-profit.breakdown' | 'sales.orders.trend' | 'sales.orders.breakdown' | 'sales.aov.trend' | 'sales.aov.breakdown' | 'sales.channels' | 'sales.channels.share-over-time' | 'sales.channels.by-outlet' | 'sales.order-types' | 'sales.order-types.share-over-time' | 'sales.order-types.by-outlet' | 'sales.dayparts' | 'sales.dayparts.share-over-time' | 'sales.dayparts.by-outlet' | 'sales.payment-methods' | 'sales.payment-methods.share-over-time' | 'sales.payment-methods.by-outlet' | 'operations.prep-time' | 'operations.serve-time' | 'operations.delivery-time' | 'operations.outlets-by-time' | 'operations.fulfillment-rate' | 'operations.cancellation-rate' | 'operations.refund-rate' | 'operations.outlets-by-rate' | 'operations.prep-time.trend' | 'operations.prep-time.breakdown' | 'operations.serve-time.trend' | 'operations.serve-time.breakdown' | 'operations.delivery-time.trend' | 'operations.delivery-time.breakdown' | 'operations.fulfillment-rate.trend' | 'operations.fulfillment-rate.breakdown' | 'operations.cancellation-rate.trend' | 'operations.cancellation-rate.breakdown' | 'operations.refund-rate.trend' | 'operations.refund-rate.breakdown' | 'outlets.same-store-growth' | 'outlets.sales-per-outlet' | 'outlets.new-outlet-performance' | 'outlets.ranking' | 'outlets.all' | 'outlets.same-store-growth.trend' | 'outlets.same-store-growth.breakdown' | 'outlets.sales-per-outlet.trend' | 'outlets.sales-per-outlet.breakdown' | 'outlets.sales-since-opening' | 'outlets.new-outlets' | 'menu.food-cost' | 'menu.average-selling-price' | 'menu.engineering' | 'menu.units-sold' | 'menu.top-10-items-share' | 'menu.items-with-no-sales' | 'menu.movers' | 'menu.items' | 'menu.food-cost.trend' | 'menu.food-cost.breakdown' | 'menu.average-selling-price.trend' | 'menu.average-selling-price.breakdown' | 'menu.units-sold.trend' | 'menu.top-10-items-share.trend' | 'menu.top-10-items-share.breakdown' | 'menu.items-with-no-sales.list' | 'members.active-members' | 'members.new-members' | 'members.member-retention-rate' | 'members.members-at-risk' | 'members.acquisition-funnel' | 'members.active-members.trend' | 'members.active-members.breakdown' | 'members.new-members.trend' | 'members.new-members.breakdown' | 'members.member-retention-rate.trend' | 'members.member-retention-rate.breakdown' | 'members.recency-distribution' | 'rewards.member-sales-share' | 'rewards.member-vs-non-member-order-value' | 'rewards.reward-cost' | 'rewards.points-outstanding' | 'rewards.members-by-tier' | 'rewards.member-sales-share.trend' | 'rewards.member-sales-share.breakdown' | 'rewards.member-vs-non-member-order-value.trend' | 'rewards.member-vs-non-member-order-value.breakdown' | 'rewards.reward-cost.trend' | 'rewards.reward-cost.breakdown' | 'rewards.liability-against-member-sales' | 'rewards.points-outstanding.breakdown';
export type CardKind = 'today' | 'kpi' | 'chart' | 'table';
export type HoursCardData = {
readonly metric: MetricData,
readonly byHour: HourFigureData[],
readonly byWeekdayHour: HourFigureData[],
};
export type KpiCardData = {
readonly metric: MetricData,
readonly notes: MemberNotesData | RewardNotesData | null,
};
export type MonthlyTrendCardData = {
readonly metric: MetricData,
readonly months: MonthPointData[],
};
export type SameStoreTrendCardData = {
readonly metric: MetricData,
readonly net: MetricData,
readonly outletsCounted: number,
readonly outletsSelling: number,
};
export type TrendCardData = {
readonly metric: MetricData,
readonly compare: Record<string, MetricData>,
};
