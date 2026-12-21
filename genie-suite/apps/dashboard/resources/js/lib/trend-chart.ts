import { buildAxisTicks, buildRangeAxisTicks } from '@genie/ui/lib/charts';
import type { MetricFormat } from '@/data/metrics';
import { parseIsoDate } from '@/lib/date-range';
import {
    dayMonthText,
    dayText,
    hourText,
    shortMonthText,
    spanText,
} from '@/lib/date-text';
import { formatDurationMmSs, formatNumber } from '@/lib/format';
import type { TrendInterval } from '@/types/generated/Shared';

/**
 * The Dashboard's trend chart (hi-fi v0.1 `.m1-chart`), as pure helpers:
 * the points a period draws (hi-fi v1.2's interval rule), the value axis,
 * which points get a label and how the labels read. `TrendChart.vue` draws
 * from these.
 */

const DAY_MS = 86_400_000;

function utcDay(iso: string): number {
    return Date.parse(`${iso}T00:00:00Z`);
}

function isoOf(ms: number): string {
    return new Date(ms).toISOString().slice(0, 10);
}

/** Every day from `start` to `end`, both included, as YYYY-MM-DD. */
export function daysBetween(start: string, end: string): string[] {
    const from = utcDay(start);
    const to = utcDay(end);

    if (!Number.isFinite(from) || !Number.isFinite(to) || to < from) {
        return [];
    }

    return Array.from(
        { length: Math.round((to - from) / DAY_MS) + 1 },
        (_, i) => isoOf(from + i * DAY_MS),
    );
}

/** One point of a trend: the days it covers, or an hour of its day. */
export type ChartPoint = {
    /** Its first day, YYYY-MM-DD. */
    start: string;
    /** Its last day. */
    end: string;
    /** The hour of the day (0 to 23) for a point an hour, else null. */
    hour: number | null;
};

/**
 * The points a period draws at `interval` (MetricData::interval), as the
 * server cuts them (TrendPoints): a day's 24 hours; every day; seven days
 * counted back from the last day, so the first week may be short; or the
 * calendar's months or years, cut to the period. A measure's series lines up
 * with them by position.
 */
export function trendPoints(
    start: string,
    end: string,
    interval: TrendInterval,
): ChartPoint[] {
    const days = daysBetween(start, end);

    if (days.length === 0) {
        return [];
    }

    const span = (from: number, to: number): ChartPoint => ({
        start: days[from],
        end: days[to],
        hour: null,
    });

    switch (interval) {
        case 'hour':
            return Array.from({ length: 24 }, (_, hour) => ({
                start: days[0],
                end: days[0],
                hour,
            }));
        case 'day':
            return days.map((_, i) => span(i, i));
        case 'week': {
            const weeks: ChartPoint[] = [];

            for (let last = days.length - 1; last >= 0; last -= 7) {
                weeks.unshift(span(Math.max(0, last - 6), last));
            }

            return weeks;
        }
        case 'month':
        case 'year': {
            const key = (iso: string) =>
                interval === 'month' ? iso.slice(0, 7) : iso.slice(0, 4);
            const slices: ChartPoint[] = [];
            let first = 0;

            days.forEach((day, i) => {
                if (i === days.length - 1 || key(days[i + 1]) !== key(day)) {
                    slices.push(span(first, i));
                    first = i + 1;
                }
            });

            return slices;
        }
    }
}

/** A series (MetricData::series) on `count` points: by position, null past its end. */
export function onPoints(
    series: readonly (number | null)[],
    count: number,
): (number | null)[] {
    return Array.from({ length: count }, (_, i) => series[i] ?? null);
}

/**
 * The points from the first to the last where any of `series` has a figure
 * other than zero: the hours a day traded, so a day's chart leaves out the
 * night. Null when there is none.
 */
export function tradedSpan(
    series: readonly (readonly (number | null)[])[],
): [number, number] | null {
    let first = Infinity;
    let last = -1;

    for (const values of series) {
        values.forEach((value, i) => {
            if (value !== null && value !== 0) {
                first = Math.min(first, i);
                last = Math.max(last, i);
            }
        });
    }

    return last < 0 ? null : [first, last];
}

function dateOf(iso: string): Date {
    return parseIsoDate(iso) ?? new Date(`${iso}T00:00:00`);
}

/** A point's x-axis label: 10am, 19 May (a day or a week's first), Aug 25, 2025. */
export function pointLabel(point: ChartPoint, interval: TrendInterval): string {
    switch (interval) {
        case 'hour':
            return hourText(point.hour ?? 0);
        case 'day':
        case 'week':
            return dayLabel(point.start);
        case 'month':
            return monthLabel(point.start);
        case 'year':
            return point.start.slice(0, 4);
    }
}

/**
 * A point's name in the tooltip, as the Guidelines name a range: "10am–11am,
 * Thu, 5 Nov 2026", "Tue, 7 Jul 2026", "27 Jul – 2 Aug 2026", "Sep 2026",
 * "2025".
 */
export function pointName(point: ChartPoint): string {
    if (point.hour !== null) {
        return `${hourText(point.hour)}–${hourText(point.hour + 1)}, ${dayText(dateOf(point.start))}`;
    }

    return spanText({ start: dateOf(point.start), end: dateOf(point.end) });
}

/**
 * The point still in progress, or null: the one today is in, or under a
 * Today period, the last hour with figures (`lastHour`).
 */
export function pointInProgress(
    points: readonly ChartPoint[],
    today: string | null,
    lastHour: number | null = null,
): number | null {
    if (!today) {
        return null;
    }

    const index = points.findIndex((point) =>
        point.hour !== null
            ? point.start === today && point.hour === lastHour
            : point.start <= today && today <= point.end,
    );

    return index < 0 ? null : index;
}

export type ValueAxis = {
    /** Bottom to top. */
    ticks: number[];
    min: number;
    max: number;
};

/**
 * The value axis over every value drawn, around the values (hi-fi v1.2), so
 * a line's movement fills the plot. About five lines. A flat line sits in
 * the middle of a band a tenth either side of it; nothing but zeros reads
 * from 0 to 1.
 */
export function valueAxis(values: readonly number[]): ValueAxis {
    const finite = values.filter(Number.isFinite);
    const high = finite.length ? Math.max(...finite) : 0;
    const low = finite.length ? Math.min(...finite) : 0;
    const flat = Math.abs(high) / 10;

    const ticks =
        high > low
            ? buildRangeAxisTicks(low, high, 4)
            : high !== 0
              ? buildRangeAxisTicks(low - flat, high + flat, 4)
              : buildAxisTicks(1, 4);
    const ascending = [...ticks].sort((a, b) => a - b);

    return {
        ticks: ascending,
        min: ascending[0],
        max: ascending[ascending.length - 1],
    };
}

/** A value axis label, short: RM 5.5M, RM 30k, 1.2k, 45%, 4:30. */
export function axisLabel(format: MetricFormat, value: number): string {
    switch (format) {
        case 'currency':
            return `RM ${compact(value)}`;
        case 'percent':
            return `${formatNumber(value, Number.isInteger(value) ? 0 : 1)}%`;
        case 'duration':
            return formatDurationMmSs(value);
        case 'count':
        case 'points':
            return compact(value);
    }
}

function compact(value: number): string {
    const size = Math.abs(value);

    if (size >= 1e6) {
        return `${trim(value / 1e6)}M`;
    }

    if (size >= 1e3) {
        return `${trim(value / 1e3)}k`;
    }

    return trim(value);
}

/** One decimal at most, none when whole: 5.5, 30. */
function trim(value: number): string {
    const rounded = Math.round(value * 10) / 10;

    return formatNumber(rounded, Number.isInteger(rounded) ? 0 : 1);
}

/** The label steps tried, smallest first, for each interval. */
const LABEL_STEPS: Record<TrendInterval, number[]> = {
    hour: [1, 2, 3, 4, 6],
    day: [1, 2, 7, 14],
    week: [1, 2, 4, 8, 13],
    month: [1, 2, 3, 6, 12],
    year: [1, 2, 5, 10],
};

/**
 * Which points get a label, by index, so at most `maxLabels` fit: every
 * point, or every Nth from the first, the smallest step for the interval
 * that fits (every week of a month, every quarter of three years).
 */
export function pointTicks(
    points: readonly ChartPoint[],
    interval: TrendInterval,
    maxLabels: number,
): number[] {
    const fit = Math.max(1, Math.floor(maxLabels));
    const step =
        LABEL_STEPS[interval].find(
            (candidate) => Math.ceil(points.length / candidate) <= fit,
        ) ?? Math.ceil(points.length / fit);

    return points.map((_, i) => i).filter((i) => i % step === 0);
}

/** An x-axis day: 19 May. */
export function dayLabel(iso: string): string {
    return dayMonthText(dateOf(iso));
}

/** An x-axis month, from its first day: Aug 25. */
export function monthLabel(iso: string): string {
    return shortMonthText(dateOf(iso));
}
