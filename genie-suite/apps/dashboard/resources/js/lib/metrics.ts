import { metricDefinitions } from '@/data/metrics';
import type { MetricDefinition, MetricFormat, MetricId } from '@/data/metrics';
import type { Better } from '@/lib/change-status';
import { noComparisonText } from '@/lib/compare-filter';
import type { Comparison } from '@/lib/compare-filter';
import {
    formatCurrency,
    formatDurationMmSs,
    formatNumber,
    formatPercent,
    formatSignedPercent,
} from '@/lib/format';
import { kpiIconFor, withKpiChrome } from '@/lib/kpi-chrome';
import { sparkOf } from '@/lib/kpi-sparkline';
import { computeTrendDelta } from '@/types/dashboard';
import type {
    DashboardFilterState,
    KpiSparkData,
    TrendDelta,
} from '@/types/dashboard';
import type { DeltaCellValue } from '@/types/dashboard-viz';
import type { MetricData } from '@/types/generated/Shared';

const NO_CHANGE: TrendDelta = { direction: 'steady', percentage: '' };

/** How computeTrendDelta words the change for each kind of figure. */
const CONTEXT_KIND: Record<MetricFormat, string> = {
    currency: 'currency',
    count: 'count',
    percent: 'percentage-point',
    duration: 'duration-seconds',
    points: 'points',
};

export function metricDefinition(id: MetricId): MetricDefinition {
    return metricDefinitions[id];
}

export function formatByKind(
    format: MetricFormat,
    value: number | null | undefined,
    reads: Pick<MetricDefinition, 'decimals' | 'signed'> = {},
): string {
    switch (format) {
        case 'currency':
            return formatCurrency(value, reads.decimals ?? 0);
        case 'percent':
            return reads.signed
                ? formatSignedPercent(value, reads.decimals)
                : formatPercent(value, reads.decimals);
        case 'duration':
            return formatDurationMmSs(value);
        case 'count':
        case 'points':
            return formatNumber(value);
    }
}

export function formatMetric(
    id: MetricId,
    value: number | null | undefined,
): string {
    const definition: MetricDefinition = metricDefinitions[id];

    return formatByKind(definition.format, value, definition);
}

/** The change against the comparison period; blank when either side is missing. */
export function metricTrend(
    id: MetricId,
    metric: MetricData | null | undefined,
): TrendDelta {
    if (metric?.value == null || metric.previous == null) {
        return NO_CHANGE;
    }

    return computeTrendDelta(
        metric.value,
        metric.previous,
        CONTEXT_KIND[metricDefinitions[id].format],
    );
}

/** The change as a table cell: relative for amounts, points for rates. */
export function changeCell(
    format: MetricFormat,
    current: number | null | undefined,
    previous: number | null | undefined,
    better: Better = 'higher',
): DeltaCellValue {
    if (current == null || previous == null) {
        return { value: '', direction: 'steady' };
    }

    const trend = computeTrendDelta(current, previous, CONTEXT_KIND[format]);

    return {
        value: trend.percentage,
        direction: trend.direction,
        better,
    };
}

/** A relative change already worked out by the backend, such as an outlet's growth. */
export function changePctCell(
    changePct: number | null | undefined,
    better: Better = 'higher',
): DeltaCellValue {
    if (changePct == null) {
        return { value: '', direction: 'steady' };
    }

    const rounded = Math.round(changePct * 10) / 10;
    const direction = rounded === 0 ? 'steady' : rounded > 0 ? 'up' : 'down';

    return {
        value: `${rounded > 0 ? '+' : ''}${formatNumber(rounded, 1)}%`,
        direction,
        better,
    };
}

/**
 * A KPI card for one measure, with the period, the comparison and the spark
 * line. `page` is the dashboard page's coverage: its last Closed Day for a
 * page to the Watermark; and what the period is compared with, with the
 * Tenant's first day with figures.
 */
export function metricSpark(
    id: MetricId,
    metric: MetricData | null | undefined,
    filters: DashboardFilterState,
    page: {
        comparison?: Comparison | null;
        dataFrom?: string | null;
    } = {},
): KpiSparkData {
    const definition: MetricDefinition = metricDefinitions[id];
    const { comparison, dataFrom } = page;
    // A monthly trend's series is the 12 months to the period's, whatever
    // the period: it fills the card.
    const spark =
        definition.trend === 'monthly'
            ? { values: metric?.series ?? [] }
            : sparkOf(metric?.series ?? [], metric?.interval ?? 'day', filters);
    // A figure with nothing to compare with says so (§7.3); one with no
    // figure at all says nothing.
    const missing = metric?.value != null && metric.previous == null;
    const noComparison =
        missing && comparison ? noComparisonText(comparison) : undefined;

    return withKpiChrome(
        {
            id,
            label: definition.label,
            tooltip: definition.tooltip,
            value: formatMetric(id, metric?.value),
            trend: metricTrend(id, metric),
            sparkline: spark.values,
            sparklineXDomain: spark.xDomain,
            icon: kpiIconFor(id, definition.label),
            noComparison,
        },
        filters,
        { better: definition.better, comparison, dataFrom },
    );
}
