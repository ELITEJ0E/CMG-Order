import type { MetricId } from '@/data/metrics';
import { formatRinggit } from '@/lib/format';
import { formatMetric, metricDefinition } from '@/lib/metrics';
import { measure as memberMeasure } from '@/routes/members';
import {
    measure as menuMeasure,
    topItemsShare as topItemsSharePage,
} from '@/routes/menu';
import { measure as operationsMeasure } from '@/routes/operations';
import {
    salesPerOutlet as salesPerOutletPage,
    sameStoreGrowth as sameStoreGrowthPage,
} from '@/routes/outlets';
import { measure as rewardMeasure } from '@/routes/rewards';
import { measure as salesMeasure } from '@/routes/sales';

/**
 * A measure page's figure in full: ringgit to the cent under RM 1,000 (an
 * AOV of RM 24.17), whole ringgit above; other formats as on the KPI card.
 */
export function formatMeasureFigure(
    id: MetricId,
    value: number | null | undefined,
): string {
    return metricDefinition(id).format === 'currency'
        ? formatRinggit(value)
        : formatMetric(id, value);
}

/** The measures with a page of their own, by their address. */
const MEASURE_PAGES: Partial<Record<MetricId, () => string>> = {
    netSales: () => salesMeasure.url('net-sales'),
    grossProfit: () => salesMeasure.url('gross-profit'),
    orders: () => salesMeasure.url('orders'),
    aov: () => salesMeasure.url('aov'),
    prepTime: () => operationsMeasure.url('prep-time'),
    serveTime: () => operationsMeasure.url('serve-time'),
    deliveryTime: () => operationsMeasure.url('delivery-time'),
    fulfillmentRate: () => operationsMeasure.url('fulfillment-rate'),
    cancellationRate: () => operationsMeasure.url('cancellation-rate'),
    refundRate: () => operationsMeasure.url('refund-rate'),
    sameStoreGrowth: () => sameStoreGrowthPage.url(),
    salesPerOutlet: () => salesPerOutletPage.url(),
    foodCost: () => menuMeasure.url('food-cost'),
    avgSellingPrice: () => menuMeasure.url('average-selling-price'),
    recipeCostPerUnit: () => menuMeasure.url('recipe-cost-per-unit'),
    unitsSold: () => menuMeasure.url('units-sold'),
    topItemsShare: () => topItemsSharePage.url(),
    activeMembers: () => memberMeasure.url('active-members'),
    newMembers: () => memberMeasure.url('new-members'),
    memberRetentionRate: () => memberMeasure.url('member-retention-rate'),
    membersAtRisk: () => memberMeasure.url('members-at-risk'),
    memberSalesShare: () => rewardMeasure.url('member-sales-share'),
    memberAovUplift: () =>
        rewardMeasure.url('member-vs-non-member-order-value'),
    rewardCost: () => rewardMeasure.url('reward-cost'),
    pointsOutstanding: () => rewardMeasure.url('points-outstanding'),
};

/** The path of the measure's page, without filters; undefined when it has none. */
export function measurePath(id: MetricId): string | undefined {
    return MEASURE_PAGES[id]?.();
}
