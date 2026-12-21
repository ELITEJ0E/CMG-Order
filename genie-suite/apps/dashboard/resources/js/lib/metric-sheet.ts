import type { SheetCell, SheetSection } from '@genie/ui/lib/page-export';
import { changeCell, numberCell, textCell } from '@genie/ui/lib/page-export';
import type { MetricId } from '@/data/metrics';
import { __ } from '@/i18n';
import { parseIsoDate } from '@/lib/date-range';
import { monthText, spanText } from '@/lib/date-text';
import { formatMetric, metricDefinition, metricTrend } from '@/lib/metrics';
import { pointName, trendPoints } from '@/lib/trend-chart';
import type { MetricData } from '@/types/generated/Shared';

/**
 * A measure's figures in the Excel export (step 13): the figure against its
 * comparison with the change, as its KPI card shows them, then the points
 * its line draws, each beside the comparison's point it is set against.
 */

/** The days the figures cover: the period and what it is compared with. */
export interface MetricSpan {
    start: string;
    end: string;
    compareStart: string | null;
    compareEnd: string | null;
}

function span(start: string | null, end: string | null): string {
    const from = parseIsoDate(start);
    const to = parseIsoDate(end);

    return from && to ? spanText({ start: from, end: to }) : '';
}

function figure(id: MetricId, value: number | null | undefined): SheetCell {
    return value === null || value === undefined
        ? textCell(null)
        : numberCell(value, formatMetric(id, value));
}

/** The figure, its comparison and the change: the card's top. */
export function metricFigureSection(
    id: MetricId,
    metric: MetricData,
    days: MetricSpan,
    label = __(metricDefinition(id).label),
): SheetSection {
    const compared = metric.previous !== null;
    const trend = metricTrend(id, metric);

    return {
        columns: [
            '',
            span(days.start, days.end),
            ...(compared
                ? [span(days.compareStart, days.compareEnd), __('Change')]
                : []),
        ],
        rows: [
            [
                { value: label, bold: true },
                figure(id, metric.value),
                ...(compared
                    ? [
                          figure(id, metric.previous),
                          changeCell({
                              value: trend.percentage,
                              direction: trend.direction,
                          }),
                      ]
                    : []),
            ],
        ],
    };
}

/** The months a monthly line runs through: the 12 to the period's end. */
function monthsTo(end: string, count: number): string[] {
    const last = parseIsoDate(end);

    if (!last) {
        return [];
    }

    return Array.from({ length: count }, (_, i) =>
        monthText(
            new Date(last.getFullYear(), last.getMonth() - (count - 1 - i), 1),
        ),
    );
}

/**
 * The points the measure's line draws, as the chart cuts them: each named
 * as its tooltip names it, beside the comparison's point at its place. A
 * point past the figures (later today, a day still to come) is left empty.
 */
export function metricPointsSection(
    id: MetricId,
    metric: MetricData,
    days: MetricSpan,
    { title = __('Points'), label = __(metricDefinition(id).label) } = {},
): SheetSection | null {
    if (metric.series.length === 0) {
        return null;
    }

    if (metricDefinition(id).trend === 'monthly') {
        const months = monthsTo(days.end, metric.series.length);

        return {
            title,
            columns: [__('Month'), label],
            rows: metric.series.map((value, i) => [
                textCell(months[i] ?? ''),
                figure(id, value),
            ]),
        };
    }

    const points = trendPoints(days.start, days.end, metric.interval);
    const before =
        days.compareStart && days.compareEnd
            ? trendPoints(days.compareStart, days.compareEnd, metric.interval)
            : [];
    const compared = metric.previousSeries.some((value) => value !== null);
    const count = Math.min(
        points.length,
        Math.max(metric.series.length, metric.previousSeries.length),
    );

    return {
        title,
        columns: [
            __('Point'),
            label,
            ...(compared ? [__('Compared Point'), __('Comparison')] : []),
        ],
        rows: points
            .slice(0, count)
            .map((point, i) => [
                textCell(pointName(point)),
                figure(id, metric.series[i]),
                ...(compared
                    ? [
                          textCell(before[i] ? pointName(before[i]) : null),
                          figure(id, metric.previousSeries[i]),
                      ]
                    : []),
            ]),
    };
}
