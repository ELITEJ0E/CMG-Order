import type {
    DashboardFilterOptions,
    DashboardFilterState,
    TrendDelta,
} from '@/types/dashboard';
import type { Brand, MetricTrend } from '@/types/overview';

export type MenuSectionId = 'items' | 'categories';

export type MenuSortKey = 'gross' | 'qty' | 'share';

export type MenuPerformanceViewMode = 'table' | 'chart';

export type MenuItemStatus = 'top-seller' | 'normal' | 'low-performer';

export interface MenuProductDetail {
    gross: string;
    quantity: number;
}

export interface MenuSummaryMetric {
    id: string;
    key?: keyof MenuMetricsSummary;
    detailKey?: keyof MenuMetricsSummary;
    label: string;
    description: string;
    value: string;
    detail?: string | MenuProductDetail;
    tooltip: string;
    trend?: MetricTrend;
    trendLabel?: string;
}

export interface MenuMetricsSummary {
    totalItems: number;
    bestSeller: string;
    bestSellerDetail: MenuProductDetail;
    lowestPerformer: string;
    lowestPerformerDetail: MenuProductDetail;
    avgRevenuePerItem: string;
    grossSales: string;
    recipeFoodCost: string;
    idealFoodCost: string;
    grossProfit: string;
    grossMarginPct: string;
    recipeFoodCostPct: string;
    idealFoodCostPct: string;
    /** Monthly: day-of-month ("1".."N") → menu-item gross sales. */
    dailyGrossSales?: Record<string, number> | number[];
    /** Monthly: day-of-month ("1".."N") → outlet gross profit. */
    dailyGrossProfit: Record<string, number>;
    trends?: Partial<
        Record<'grossSales' | 'grossProfit' | 'grossMarginPct', TrendDelta>
    >;
}

export interface MenuItemPerformanceRow {
    id: string;
    rank: number;
    name: string;
    category: string;
    gross: number;
    grossFormatted: string;
    qty: number;
    qtyFormatted: string;
    share: number;
    shareFormatted: string;
    channels: string[];
    status: MenuItemStatus;
}

export interface MenuCategoryPerformanceRow {
    id: string;
    name: string;
    itemCount: number;
    gross: number;
    grossFormatted: string;
    qty: number;
    qtyFormatted: string;
    share: number;
    shareFormatted: string;
}

export interface MenuSectionTab {
    id: MenuSectionId;
    label: string;
}

export interface MenuData {
    pageTitle: string;
    stickyBadge: string;
    userInitials: string;
    brands: Brand[];
    activeBrandId: string;
    sectionTabs: MenuSectionTab[];
    dataHealthMessage: string;
    dataHealthCta: string;
    filters: DashboardFilterState;
    filterOptions: DashboardFilterOptions;
    itemSummaryMetrics: MenuSummaryMetric[];
    categorySummaryMetrics: MenuSummaryMetric[];
    items: MenuItemPerformanceRow[];
    categories: MenuCategoryPerformanceRow[];
}
