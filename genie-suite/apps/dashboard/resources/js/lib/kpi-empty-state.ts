import type { DashboardKpiCardId, DashboardPeriod } from '@/types/dashboard';

const EMPTY_MESSAGES: Record<DashboardPeriod, string> = {
    daily: 'No transactions recorded today.',
    weekly: 'No transactions recorded this week.',
    monthly: 'No transactions recorded this month.',
    quarterly: 'No transactions recorded this quarter.',
    'half-yearly': 'No transactions recorded this half year.',
    yearly: 'No transactions recorded this year.',
    custom: 'No transactions recorded for this period.',
};

const SALES_DEPENDENT_KPI_IDS = new Set<DashboardKpiCardId>([
    'total-sales',
    'gross-profit',
    'gross-margin',
    'orders',
    'aov',
    'food-cost',
]);

export function kpiEmptyMessage(period: DashboardPeriod): string {
    return EMPTY_MESSAGES[period];
}

export function resolveKpiEmptyMessage(
    _id: DashboardKpiCardId,
    period: DashboardPeriod,
): string {
    return kpiEmptyMessage(period);
}

export function hasSalesTransactions(orders: number): boolean {
    return orders > 0;
}

export function isKpiEmpty(
    id: DashboardKpiCardId,
    options: {
        period: DashboardPeriod;
        orders: number;
        activeMembersUnavailable?: boolean;
    },
): boolean {
    if (id === 'active-members') {
        return options.activeMembersUnavailable ?? false;
    }

    // Like-for-like growth is always shown (hifi); it is not gated on period orders.
    if (id === 'same-store-growth') {
        return false;
    }

    if (SALES_DEPENDENT_KPI_IDS.has(id)) {
        return !hasSalesTransactions(options.orders);
    }

    return false;
}
