import type { KpiCardData, KpiSentiment } from '@genie/ui/components/kpi';
import type { CompareAlign, CompareMode } from '@genie/ui/lib/period';
import type { BriefQuote } from '@/lib/brief-quote';
import {
    formatSignedCompactCurrency,
    formatSignedDurationMmSs,
    formatSignedNumber,
    formatSignedPercent,
} from '@/lib/format';
import type { AskAnswerData } from '@/types/generated/Ask';
import type { SalesMetricsSummaryData } from '@/types/generated/Sales';
import type { MenuMetricsSummary } from '@/types/menu';
import type { DailySalesSparklines } from '@/types/sales';

export type DashboardPeriod =
    | 'daily'
    | 'weekly'
    | 'monthly'
    | 'quarterly'
    | 'half-yearly'
    | 'yearly'
    | 'custom';

/** What the period is compared with, and how a year back lines up (`@genie/ui/lib/period`). */
export type { CompareAlign, CompareMode };

export interface DashboardFilterOption {
    id: string;
    label: string;
    region?: string | null;
}

export interface OutletRegionGroup {
    region: string;
    outlets: DashboardFilterOption[];
}

export interface DashboardFilterState {
    outlets: string[];
    channels: string[];
    orderTypes: string[];
    period: DashboardPeriod;
    startDate: string;
    endDate: string;
    compareStartDate: string;
    compareEndDate: string;
    compare: CompareMode;
    align: CompareAlign;
}

export interface DashboardFilterOptions {
    outlets: DashboardFilterOption[];
    channels: DashboardFilterOption[];
    orderTypes: DashboardFilterOption[];
    periods: DashboardFilterOption[];
    months: DashboardFilterOption[];
    years: DashboardFilterOption[];
}

export type {
    DailySalesSparklines,
    MenuMetricsSummary,
    SalesMetricsSummaryData,
};

export type MetricTrend = 'up' | 'down' | 'steady';

export interface TrendDelta {
    direction: MetricTrend;
    percentage: string;
    context?: string;
    /** Raw previous-period value, carried through for withKpiChrome's
     * previous-value display — not for re-deriving percentage/context,
     * which are already computed above. */
    rawPreviousValue?: number;
}

/**
 * Trend shape as generated from PHP Data classes (MetricTrendBuilder is the
 * only producer): the previous-period raw value plus what kind of delta
 * note (if any) the source metric carries. Percentage/context strings are
 * never shipped from PHP — resolveTrendDelta/computeTrendDelta format them
 * here, the one place that decides what a trend looks like on screen (see
 * ADR-014 Extension 2026-08-27).
 */
export type RawTrend = { previousValue: number | null; contextKind: string };

function formatTrendContext(
    delta: number,
    contextKind: string,
): string | undefined {
    switch (contextKind) {
        case 'currency':
            return `(${formatSignedCompactCurrency(delta)})`;
        case 'count':
            return `(${formatSignedNumber(delta)})`;
        case 'points':
            return `(${formatSignedNumber(delta)} pts)`;
        case 'duration-seconds':
            return `(${formatSignedDurationMmSs(delta)})`;
        default:
            return undefined;
    }
}

/**
 * Computes a trend delta from two raw values already in hand — used both by
 * resolveTrendDelta (unwrapping a backend RawTrend) and by client-derived
 * ratios (e.g. domain-kpis.ts's sales-per-customer) that never had a
 * backend RawTrend to begin with.
 */
export function computeTrendDelta(
    current: number,
    previous: number,
    contextKind: string,
): TrendDelta {
    const delta = current - previous;
    const direction: MetricTrend =
        Math.abs(delta) < 0.0001 ? 'steady' : delta > 0 ? 'up' : 'down';

    // Percentage-of-something metrics (margin, rate, penetration, …) report
    // their delta as percentage points (`+2.4pp`), not a relative % of the
    // rate itself — see MetricTrendBuilder::buildPercentagePointTrend().
    if (contextKind === 'percentage-point') {
        return {
            direction,
            percentage:
                direction === 'steady'
                    ? '0.0pp'
                    : `${formatSignedNumber(delta, 1)}pp`,
            context: formatTrendContext(delta, contextKind),
            rawPreviousValue: previous,
        };
    }

    if (direction === 'steady') {
        return {
            direction,
            percentage: '0%',
            context: formatTrendContext(0, contextKind),
            rawPreviousValue: previous,
        };
    }

    const percentage =
        previous > 0
            ? formatSignedPercent((delta / previous) * 100)
            : direction === 'up'
              ? '+100.0%'
              : '-100.0%';

    return {
        direction,
        percentage,
        context: formatTrendContext(delta, contextKind),
        rawPreviousValue: previous,
    };
}

/**
 * Resolves a backend-shipped RawTrend against the metric's current value.
 * `previousValue === null` means "no previous period to compare" (e.g. a
 * missing mart) — the whole trend row stays hidden, same as the old
 * MetricTrendBuilder::empty() sentinel.
 */
export function resolveTrendDelta(
    current: number | null | undefined,
    trend: RawTrend | undefined,
): TrendDelta | undefined {
    if (!trend) {
        return undefined;
    }

    if (
        trend.previousValue === null ||
        current === null ||
        current === undefined
    ) {
        return { direction: 'steady', percentage: '' };
    }

    return computeTrendDelta(current, trend.previousValue, trend.contextKind);
}

export type { KpiSentiment };

/** A spark KPI card's figures: the shared card's, with the Dashboard's measure ID. */
export interface KpiSparkData extends KpiCardData {
    id: string;
    trend: TrendDelta;
    sparkline: number[] | Record<string, number>;
    /** In place of the change where the comparison has no figures: "No data for 2024". */
    noComparison?: string;
    /** On the comparison line where the comparison has part of its figures: "Data from 1 Jan 2025 only". */
    comparisonHover?: string;
}

export interface KpiGaugeData {
    id: string;
    label: string;
    value: string;
    tooltip: string;
    gaugeValue: number;
    gaugeMarker?: number;
    gaugeFill?: string;
    subLabel?: string;
    subText?: string;
    subTextClass?: string;
}

export interface KpiSplitData {
    id: string;
    label: string;
    value: string;
    total: string;
    tooltip: string;
    trend: TrendDelta;
    activePercent: number;
    subText: string;
}

export interface OutletRank {
    rank: number;
    id?: string | null;
    name: string;
    revenue: string;
    orders: string;
    growthPercent: string;
    deltaAmount: string;
    direction: MetricTrend;
}

export interface OutletRankGroup {
    title: string;
    titleClass: string;
    items: OutletRank[];
}

export interface OutletMapDatum {
    id: string;
    name: string;
    netSales: number;
    orders: number;
    growthPercent: number | null;
    region?: string | null;
    marginPct?: number | null;
    recipeFoodCostPct?: number | null;
    latitude?: number | null;
    longitude?: number | null;
    geoPrecision?: string | null;
    pane?: 'peninsular' | 'borneo' | null;
}

export type OutletMapColorMode = 'growth' | 'margin';

export interface AskMessage {
    id: string;
    role: 'bot' | 'user';
    content: string;
    /** The brief or item a question was asked about, quoted above it. */
    quote: BriefQuote | null;
    /** Beely's structured answer: a card to draw instead of the text. */
    answer: AskAnswerData | null;
    status: 'pending' | 'queued' | 'complete' | 'failed';
    errorMessage: string | null;
}

export interface AskChatState {
    id: number;
    status: string;
    isAwaitingReply: boolean;
    /** When its first question was asked (ISO 8601); null for an empty chat. */
    startedAt: string | null;
}

export type DashboardKpiCardKind = 'spark' | 'gauge' | 'split';

export type DashboardKpiCardId =
    | 'total-sales'
    | 'gross-profit'
    | 'gross-margin'
    | 'orders'
    | 'aov'
    | 'active-members'
    | 'food-cost'
    | 'same-store-growth';

export interface DashboardKpiCardLayoutItem {
    id: DashboardKpiCardId;
    kind: DashboardKpiCardKind;
}
