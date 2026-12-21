import { buildAxisTicks, buildRangeAxisTicks } from '@genie/ui/lib/charts';
import { __, formatAxisMonth, formatCompact, formatDate, formatDateSpan, formatDayMonth, formatYearMonth } from '@/i18n';
import type { AnalyticsPeriod, TrendInterval } from '@/types/cdp';

/**
 * The design system's trend chart as pure helpers (the Dashboard's `lib/trend-chart.ts` and `lib/figure-picks.ts`,
 * copied): the points a chart draws, the value axis, which points get a label, and the figures picked on a trend
 * card's tiles, each in its own colour and on its unit's scale. `components/charts/TrendChart.vue` draws from these.
 */

/** One point of a trend: its x-axis label and its name in the tooltip. */
export type ChartPoint = {
    /** "6 Oct", "Oct 26". */
    label: string;
    /** "6 Oct 2026". */
    name: string;
};

/** The label steps tried, smallest first: every day, every other, a week, a fortnight; every month, every other... */
export const DAY_STEPS = [1, 2, 7, 14];
export const WEEK_STEPS = [1, 2, 4, 8];
export const MONTH_STEPS = [1, 2, 3, 6, 12];

/** A point a day, from calendar dates (`2026-10-06`). */
export function dayPoints(days: readonly string[]): ChartPoint[] {
    return days.map((day) => ({ label: formatDayMonth(day), name: formatDate(day) }));
}

/**
 * The points of a period's trends and spark lines (HITL 54, the Dashboard's `pointLabel` and `pointName`): a day or a
 * week by its first day ("6 Oct"), a month by its name ("Oct 26"), a year by its number; in the tooltip a day as
 * "6 Oct 2026", a week as "6 – 12 Oct 2026", a whole month as "Oct 2026", and a month the period cuts by its dates.
 */
export function periodPoints(period: Pick<AnalyticsPeriod, 'interval' | 'points'>): ChartPoint[] {
    return period.points.map(({ start, end }) => {
        const wholeMonth = start.endsWith('-01') && end.slice(0, 7) === start.slice(0, 7) && lastOfMonth(end);

        switch (period.interval) {
            case 'day':
                return { label: formatDayMonth(start), name: formatDate(start) };
            case 'week':
                return { label: formatDayMonth(start), name: start === end ? formatDate(start) : formatDateSpan(start, end) };
            case 'month':
                return { label: formatAxisMonth(start.slice(0, 7)), name: wholeMonth ? formatYearMonth(start.slice(0, 7)) : formatDateSpan(start, end) };
            case 'year':
                return { label: start.slice(0, 4), name: start.endsWith('-01-01') && end.endsWith('-12-31') ? start.slice(0, 4) : formatDateSpan(start, end) };
        }
    });
}

/** The x-axis label steps for an interval: every day, every other, a week, a fortnight; weeks; months. */
export function intervalSteps(interval: TrendInterval): readonly number[] {
    return interval === 'day' ? DAY_STEPS : interval === 'week' ? WEEK_STEPS : MONTH_STEPS;
}

/** What a measure's trend shows, for a screen reader: "Vouchers Used each week of the chosen dates". */
export function pointsLabel(measure: string, interval: TrendInterval): string {
    switch (interval) {
        case 'day':
            return __(':measure each day of the chosen dates', { measure });
        case 'week':
            return __(':measure each week of the chosen dates', { measure });
        case 'month':
            return __(':measure each month of the chosen dates', { measure });
        case 'year':
            return __(':measure each year of the chosen dates', { measure });
    }
}

function lastOfMonth(iso: string): boolean {
    const [year, month, day] = iso.split('-').map(Number);

    return new Date(Date.UTC(year, month, 0)).getUTCDate() === day;
}

/** A point a month, from calendar months (`2026-10`). */
export function monthPoints(months: readonly string[]): ChartPoint[] {
    return months.map((month) => ({ label: formatAxisMonth(month), name: formatYearMonth(month) }));
}

/** A count's axis label, short ("10K"); a gridline between whole numbers has none, as the prototype's (`fmtY`). */
export function countAxis(value: number): string {
    return Number.isInteger(value) ? formatCompact(value) : '';
}

export type ValueAxis = {
    /** Bottom to top. */
    ticks: number[];
    min: number;
    max: number;
};

/**
 * The value axis over every value drawn, around the values (hi-fi v1.2), so a line's movement fills the plot. About
 * five lines. A flat line sits in the middle of a band a tenth either side of it; nothing but zeros reads from 0 to 1.
 */
export function valueAxis(values: readonly number[]): ValueAxis {
    const finite = values.filter(Number.isFinite);
    const high = finite.length ? Math.max(...finite) : 0;
    const low = finite.length ? Math.min(...finite) : 0;
    const flat = Math.abs(high) / 10;

    const ticks =
        high > low ? buildRangeAxisTicks(low, high, 4) : high !== 0 ? buildRangeAxisTicks(low - flat, high + flat, 4) : buildAxisTicks(1, 4);
    const ascending = [...ticks].sort((a, b) => a - b);

    return { ticks: ascending, min: ascending[0], max: ascending[ascending.length - 1] };
}

/**
 * Which points get a label, by index, so at most `maxLabels` fit: every point, or every Nth from the first, the
 * smallest of `steps` that fits.
 */
export function pointTicks(count: number, steps: readonly number[], maxLabels: number): number[] {
    const fit = Math.max(1, Math.floor(maxLabels));
    const step = steps.find((candidate) => Math.ceil(count / candidate) <= fit) ?? Math.ceil(count / fit);

    return Array.from({ length: count }, (_, i) => i).filter((i) => i % step === 0);
}

/**
 * Each tile's colour, by its place in the row: a series colour, not the figure's change. Beely blue, cyan, magenta,
 * amber, teal (the design system's --series-1 and --d1 to --d3, then the app's --series-5; hi-fi v1.2's `.m1-ftab`,
 * CDP prototype v1.1's `ET_COLORS`, whose fifth is teal: HITL 107).
 */
export const FIGURE_COLORS = ['var(--series-1)', 'var(--d1)', 'var(--d2)', 'var(--d3)', 'var(--series-5)'] as const;

/**
 * Compare with's eight colour slots (prototype v1.1 `shell.js` `COMPARE_COLORS`: every figure ticked and four picked
 * records), beside the figure's Beely blue: the design system's data series first (cyan, magenta, amber, purple,
 * pink), then the CDP's teal, and brown and olive, the prototype's seventh and eighth (hifi.css). Not the prototype's
 * orange and green first: the series keep clear of the status colours, and green means up.
 */
export const COMPARE_COLORS = ['var(--d1)', 'var(--d2)', 'var(--d3)', 'var(--d4)', 'var(--d5)', 'var(--series-5)', 'var(--d6)', 'var(--d7)'] as const;

/** A colour slot's colour. */
export function compareColor(slot: number | undefined): string {
    return COMPARE_COLORS[(slot ?? 0) % COMPARE_COLORS.length];
}

/**
 * Each pick's colour slot (`shell.js` `colourSlots`): a pick keeps the slot it had while it stays picked, so unpicking
 * one never repaints the rest; a new pick takes the first free slot. Past eight picks (six figures and four records,
 * on Members Messaged) the slots go round again.
 */
export function keepSlots(had: Readonly<Record<string, number>>, picks: readonly string[]): Record<string, number> {
    const kept: Record<string, number> = Object.fromEntries(picks.filter((key) => had[key] !== undefined).map((key) => [key, had[key]]));

    for (const key of picks) {
        if (kept[key] === undefined) {
            const used = Object.values(kept);
            const free = COMPARE_COLORS.findIndex((_, slot) => !used.includes(slot));
            kept[key] = free === -1 ? used.length % COMPARE_COLORS.length : free;
        }
    }

    return kept;
}

/** The picked figures by unit, in the order each unit was first picked. */
function byUnit<K extends string>(picked: readonly K[], axisOf: (key: K) => string): K[][] {
    const units: string[] = [];

    for (const key of picked) {
        if (!units.includes(axisOf(key))) {
            units.push(axisOf(key));
        }
    }

    return units.map((unit) => picked.filter((key) => axisOf(key) === unit));
}

/**
 * A trend card's tiles after one is pressed (`FigureTrendCard`): off when on (but never the last one), on when off. A
 * figure in a new unit when every scale (`scales`) is taken drops the last scale's figures to take its place, so the
 * tiles keep to three scales. Compare with on a measure page has no such limit (prototype v1.1).
 */
export function togglePick<K extends string>(picked: readonly K[], key: K, axisOf: (key: K) => string, scales = 3): K[] {
    if (picked.includes(key)) {
        return picked.length > 1 ? picked.filter((k) => k !== key) : [...picked];
    }

    const units = byUnit(picked, axisOf);
    const known = units.some((keys) => axisOf(keys[0]) === axisOf(key));

    if (known || units.length < scales) {
        return [...picked, key];
    }

    const dropped = units[units.length - 1];

    return [...picked.filter((k) => !dropped.includes(k)), key];
}
