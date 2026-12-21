/**
 * The measure registry: what each measure is called, how it reads and which way
 * is good. The backend sends raw figures (MetricData) keyed by these ids; every
 * KPI card, KPI tab and trend on the IA v0.3 pages takes its words from here.
 */
import type { Better } from '@/lib/change-status';

export type MetricFormat =
    | 'currency'
    | 'count'
    | 'percent'
    | 'duration'
    | 'points';

export interface MetricDefinition {
    label: string;
    tooltip: string;
    format: MetricFormat;
    /**
     * Which way is good: `lower` where a fall is good (prep time, food cost),
     * `neither` where a change is no judgement (Top 10 Items' Share), whose
     * change then always shows flat (lib/change-status.ts).
     */
    better: Better;
    /** The mart this measure waits for, when it has no source yet. */
    missingMart?: string;
    /**
     * The scale it shares on a chart of several figures, when that is not its
     * format: an average per order, unit or outlet is money, but not on the
     * scale of a total (hi-fi v0.1's `rm2` beside `rm`); a cost of a few
     * percent is not on the scale of a share of tens (hi-fi v1.2 sets Reward
     * Cost on the right of Member Sales Share).
     */
    axis?: 'average' | 'cost';
    /** Decimals the figure reads to, when not its format's (a small rate such as 0.65%). */
    decimals?: number;
    /** A plus before a rise, for a figure that is itself a difference, such as an uplift. */
    signed?: boolean;
    /**
     * `monthly` when its series is one point a month (the 12 months to the
     * period's), not one a day: the card's spark line then spans its months.
     */
    trend?: 'monthly';
}

export const metricDefinitions = {
    netSales: {
        label: 'Net Sales',
        tooltip: 'Sales after discounts, before tax and service charge.',
        format: 'currency',
        better: 'higher',
    },
    grossProfit: {
        label: 'Gross Profit',
        tooltip: 'Item sales less the recipe cost of the items sold.',
        format: 'currency',
        better: 'higher',
    },
    grossMargin: {
        label: 'Gross Margin',
        tooltip: 'Gross profit as a share of item sales.',
        format: 'percent',
        better: 'higher',
    },
    orders: {
        label: 'Orders',
        tooltip: 'Completed orders in the period.',
        format: 'count',
        better: 'higher',
    },
    aov: {
        label: 'Average Order Value',
        tooltip: 'Net sales divided by orders.',
        format: 'currency',
        better: 'higher',
        axis: 'average',
    },
    todaySales: {
        label: "Today's Sales",
        tooltip:
            'Net sales so far today, against the same hours of the comparison day.',
        format: 'currency',
        better: 'higher',
    },
    todayOrders: {
        label: "Today's Orders",
        tooltip:
            'Paid orders so far today, against the same hours of the comparison day.',
        format: 'count',
        better: 'higher',
    },
    prepTime: {
        label: 'Average Order Prep Time',
        tooltip: 'Average time from order to ready.',
        format: 'duration',
        better: 'lower',
    },
    serveTime: {
        label: 'Average Order Serve Time',
        tooltip: 'Average time from ready to served.',
        format: 'duration',
        better: 'lower',
    },
    deliveryTime: {
        label: 'Average Delivery Time',
        tooltip: 'Average time from order to delivered, for delivery orders.',
        format: 'duration',
        better: 'lower',
    },
    fulfillmentRate: {
        label: 'Order Fulfilment Rate',
        tooltip: 'Orders completed, as a share of orders placed.',
        format: 'percent',
        better: 'higher',
    },
    cancellationRate: {
        label: 'Cancellation Rate',
        tooltip: 'Orders cancelled, as a share of orders placed.',
        format: 'percent',
        better: 'lower',
    },
    refundRate: {
        label: 'Refund Rate',
        tooltip: 'Orders refunded, as a share of orders placed.',
        format: 'percent',
        better: 'lower',
    },
    sameStoreGrowth: {
        label: 'Same-Store Growth',
        tooltip:
            'Net sales change for outlets open a full year, against the same period last year.',
        format: 'percent',
        better: 'higher',
    },
    salesPerOutlet: {
        label: 'Sales per Outlet',
        tooltip: 'Net sales divided by the outlets that sold.',
        format: 'currency',
        better: 'higher',
        axis: 'average',
    },
    foodCost: {
        label: 'Food Cost',
        tooltip: 'Recipe cost as a share of item sales.',
        format: 'percent',
        better: 'lower',
    },
    avgSellingPrice: {
        label: 'Avg Selling Price',
        tooltip: 'Item sales divided by units sold.',
        format: 'currency',
        better: 'higher',
        axis: 'average',
    },
    recipeCostPerUnit: {
        label: 'Recipe Cost per Unit',
        tooltip: 'Recipe cost divided by units sold.',
        format: 'currency',
        better: 'lower',
        axis: 'average',
    },
    unitsSold: {
        label: 'Units Sold',
        tooltip: 'Menu items sold, add-ons included, merchandise left out.',
        format: 'count',
        better: 'higher',
    },
    topItemsShare: {
        label: "Top 10 Items' Share",
        tooltip:
            "The top 10 items' share of units sold; high means a few items carry the menu.",
        format: 'percent',
        better: 'neither',
    },
    activeMembers: {
        label: 'Active Members',
        tooltip:
            "Members within twice their usual gap between orders, the customer data platform's Active band.",
        format: 'count',
        better: 'higher',
    },
    newMembers: {
        label: 'New Members',
        tooltip: 'Members who joined in the period.',
        format: 'count',
        better: 'higher',
    },
    memberRetentionRate: {
        label: 'Member Retention Rate',
        tooltip: 'Members active a year ago who are still active today.',
        format: 'percent',
        better: 'higher',
    },
    membersAtRisk: {
        label: 'Members at Risk',
        tooltip:
            "Members in the customer data platform's At Risk band, 3 to 4 times their usual gap between orders.",
        format: 'count',
        better: 'lower',
    },
    memberSalesShare: {
        label: 'Member Sales Share',
        tooltip: "Members' share of net sales.",
        format: 'percent',
        better: 'higher',
    },
    memberAovUplift: {
        label: 'Member AOV Uplift',
        tooltip:
            "Members' average order value against a non-member order, as an uplift; the trend line is monthly.",
        format: 'percent',
        better: 'higher',
        signed: true,
        trend: 'monthly',
    },
    rewardCost: {
        label: 'Reward Cost',
        tooltip: 'The value of points redeemed as a share of member net sales.',
        format: 'percent',
        axis: 'cost',
        better: 'lower',
        decimals: 2,
    },
    pointsOutstanding: {
        label: 'Points Outstanding',
        tooltip: 'Unredeemed points at their value, with the points beside.',
        format: 'currency',
        better: 'lower',
    },
} satisfies Record<string, MetricDefinition>;

export type MetricId = keyof typeof metricDefinitions;
