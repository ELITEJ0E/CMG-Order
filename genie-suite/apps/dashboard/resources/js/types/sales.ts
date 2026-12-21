import type {
    DashboardFilterOptions,
    DashboardFilterState,
} from '@/types/dashboard';
import type { Brand, MetricTrend } from '@/types/overview';

export type SalesMetricKey =
    | 'gross'
    | 'net'
    | 'collected'
    | 'orders'
    | 'aov'
    | 'discounts';

export type SalesSectionId = 'overview' | 'channel' | 'outlet' | 'order-type';

export type PerformanceViewMode = 'table' | 'chart';

export type OutletLimit = 'top5' | 'top10' | 'top20' | 'all';

export interface SalesMetricCardData {
    id: string;
    key: SalesMetricKey;
    label: string;
    description: string;
    value: string;
    tooltip: string;
    trend: MetricTrend;
    trendLabel: string;
}

export interface SalesTrendSeries {
    labels: string[];
    gross: number[];
    net: number[];
    collected: number[];
    orders: number[];
    aov: number[];
    discounts: number[];
    campaignLaunchIndex: number;
    peakIndex: number;
    peakValue: number;
}

export interface PerformanceCell {
    value: number;
    formatted: string;
    trend: MetricTrend;
    trendLabel: string;
}

export interface PerformanceRow {
    id: string;
    name: string;
    gross: PerformanceCell;
    net: PerformanceCell;
    collected: PerformanceCell;
    orders: PerformanceCell;
    aov: PerformanceCell;
    discounts: PerformanceCell;
}

export interface SalesSectionTab {
    id: SalesSectionId;
    label: string;
}

export interface SalesPerformanceSectionData {
    id: Exclude<SalesSectionId, 'overview'>;
    title: string;
    subtitle: string;
    rows: PerformanceRow[];
}

export interface SalesData {
    pageTitle: string;
    stickyBadge: string;
    userInitials: string;
    brands: Brand[];
    activeBrandId: string;
    sectionTabs: SalesSectionTab[];
    filters: DashboardFilterState;
    filterOptions: DashboardFilterOptions;
    metrics: SalesMetricCardData[];
    trend: SalesTrendSeries;
    trendPeriodLabel: string;
    performanceSections: SalesPerformanceSectionData[];
    metricDefinitions: string;
    orderTypeDefinitions: string;
}

/** Monthly series: day-of-month ("1".."N") → value, through last day with data. */
export type DailySalesMetricSeries = Record<string, number>;

/** Positional previous-period series — index N aligns with day N of the current series. */
export type DailySalesMetricList = number[];

export type DailySalesMetricValues =
    | DailySalesMetricSeries
    | DailySalesMetricList;

export interface DailySalesSparklines {
    labels: string[];
    gross: DailySalesMetricSeries;
    collected: DailySalesMetricSeries;
    net: DailySalesMetricSeries;
    orders: DailySalesMetricSeries;
    aov: DailySalesMetricSeries;
    discounts: DailySalesMetricSeries;
}

/** Previous-period daily series: always positional lists for chart alignment. */
export interface PreviousDailySalesSeries {
    labels: string[];
    gross: DailySalesMetricList;
    collected: DailySalesMetricList;
    net: DailySalesMetricList;
    orders: DailySalesMetricList;
    aov: DailySalesMetricList;
    discounts: DailySalesMetricList;
}

/** Hourly net sales series padded for hours 0–23. */
export interface HourlySalesSeries {
    labels: string[];
    net: number[];
    previousNet?: number[];
}
