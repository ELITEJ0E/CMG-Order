import { dateText, monthRangeText, monthText, rangeText } from '../date-text';
import {
    addDays,
    endOfMonth,
    isAfterDay,
    isBeforeDay,
    isSameDay,
    isWholeMonth,
    normalizeRange,
    startOfDay,
    startOfMonth,
} from './date-range';
import type { DateRange } from './date-range';

/**
 * The Period pill, as the Period and Comparison Guidelines word it: the presets, what kind of period a range is, its name and
 * hover text, and how ‹ › step it. Every range ends by `today`, the
 * business date the server sends, never the browser's clock.
 */

export type PeriodPresetId =
    | 'today'
    | 'yesterday'
    | 'last-7-days'
    | 'last-28-days'
    | 'last-91-days'
    | 'this-month'
    | 'last-month'
    | 'year-to-date'
    | 'last-12-months';

/** A preset, else a single day, a whole month, a whole year, or a custom range. */
export type PeriodKind = PeriodPresetId | 'day' | 'month' | 'year' | 'custom';

/** The presets' names: labels, so in title case (D1). */
export const PERIOD_PRESET_LABELS: Record<PeriodPresetId, string> = {
    today: 'Today',
    yesterday: 'Yesterday',
    'last-7-days': 'Last 7 Days',
    'last-28-days': 'Last 28 Days',
    'last-91-days': 'Last 91 Days',
    'this-month': 'This Month',
    'last-month': 'Last Month',
    'year-to-date': 'Year to Date',
    'last-12-months': 'Last 12 Months',
};

/** The popover's preset list, in its groups (§5.1); Custom Range follows them. */
export const PERIOD_PRESET_GROUPS: PeriodPresetId[][] = [
    ['today', 'yesterday'],
    ['last-7-days', 'last-28-days', 'last-91-days'],
    ['this-month', 'last-month', 'year-to-date', 'last-12-months'],
];

function days(start: Date, end: Date): DateRange {
    return normalizeRange(start, end);
}

function lastDays(count: number, today: Date): DateRange {
    return days(addDays(today, 1 - count), today);
}

export function periodPresetRange(id: PeriodPresetId, today: Date): DateRange {
    const day = startOfDay(today);

    switch (id) {
        case 'today':
            return days(day, day);
        case 'yesterday':
            return days(addDays(day, -1), addDays(day, -1));
        case 'last-7-days':
            return lastDays(7, day);
        case 'last-28-days':
            return lastDays(28, day);
        case 'last-91-days':
            return lastDays(91, day);
        case 'this-month':
            return days(startOfMonth(day), day);
        case 'last-month': {
            const first = new Date(day.getFullYear(), day.getMonth() - 1, 1);

            return days(first, endOfMonth(first));
        }
        case 'year-to-date':
            return days(new Date(day.getFullYear(), 0, 1), day);
        case 'last-12-months': {
            const first = new Date(day.getFullYear() - 1, day.getMonth(), 1);
            const lastMonth = new Date(day.getFullYear(), day.getMonth() - 1, 1);

            return days(first, endOfMonth(lastMonth));
        }
    }
}

function sameRange(a: DateRange, b: DateRange): boolean {
    return isSameDay(a.start, b.start) && isSameDay(a.end, b.end);
}

function isWholeYear(range: DateRange): boolean {
    const year = range.start.getFullYear();

    return isSameDay(range.start, new Date(year, 0, 1)) && isSameDay(range.end, new Date(year, 11, 31));
}

export function periodKind(range: DateRange, today: Date): PeriodKind {
    for (const id of PERIOD_PRESET_GROUPS.flat()) {
        if (sameRange(range, periodPresetRange(id, today))) {
            return id;
        }
    }

    if (isSameDay(range.start, range.end)) {
        return 'day';
    }

    if (isWholeMonth(range)) {
        return 'month';
    }

    return isWholeYear(range) ? 'year' : 'custom';
}

/** The name of a period that is not a preset (§5.2): "Sat, 31 Oct 2026", "Sep 2026", "2025", or its days. */
export function periodText(range: DateRange, kind: PeriodKind): string {
    if (kind === 'month') {
        return monthText(range.start);
    }

    if (kind === 'year') {
        return String(range.start.getFullYear());
    }

    return rangeText(range);
}

/**
 * The period as a sentence ends with it, for an empty list's line (hi-fi
 * v1.1 "one centred line naming the period"): "today", "yesterday", "in the
 * last 28 days", "this month", "last month", "in the year to date", "on 2
 * Nov 2026", "in Sep 2026", "in 2026", "in 2–8 Mar 2026".
 */
export function periodPhrase(range: DateRange, today: Date): string {
    const kind = periodKind(range, today);

    switch (kind) {
        case 'today':
        case 'yesterday':
        case 'this-month':
        case 'last-month':
            return PERIOD_PRESET_LABELS[kind].toLowerCase();
        case 'last-7-days':
        case 'last-28-days':
        case 'last-91-days':
        case 'last-12-months':
        case 'year-to-date':
            return `in the ${PERIOD_PRESET_LABELS[kind].toLowerCase()}`;
        case 'day':
            return `on ${dateText(range.start)}`;
        default:
            return `in ${periodText(range, kind)}`;
    }
}

/**
 * The Period pill's hover text (§5.2): the exact dates, once, where the
 * pill does not give them. Today runs to `time`, the hour its figures
 * reach ("Mon, 2 Nov 2026 to 11:42am"); Last 12 Months names its months.
 * Null for a day or a custom range, whose pill is exact.
 */
export function periodHover(range: DateRange, kind: PeriodKind, time?: string | null): string | null {
    switch (kind) {
        case 'day':
        case 'custom':
            return null;
        case 'today':
            return time ? `${rangeText(range)} to ${time}` : rangeText(range);
        case 'last-12-months':
            return monthRangeText(range);
        default:
            return rangeText(range);
    }
}

export type StepUnit = 'day' | 'month' | 'year';

/** What ‹ › move: a day, a month or a year; rolling and custom ranges do not step. */
export function stepUnit(kind: PeriodKind): StepUnit | null {
    switch (kind) {
        case 'today':
        case 'yesterday':
        case 'day':
            return 'day';
        case 'this-month':
        case 'last-month':
        case 'month':
            return 'month';
        case 'year-to-date':
        case 'year':
            return 'year';
        default:
            return null;
    }
}

/**
 * The period a step back (-1) or forward (1) from `range`, or null when it
 * cannot step or would leave the days with data. The current month and
 * year end today.
 */
export function stepPeriod(range: DateRange, direction: -1 | 1, today: Date, earliest: Date): DateRange | null {
    const unit = stepUnit(periodKind(range, today));

    if (unit === 'day') {
        const day = addDays(range.start, direction);

        return isAfterDay(day, today) || isBeforeDay(day, earliest) ? null : days(day, day);
    }

    if (unit === 'month') {
        const first = new Date(range.start.getFullYear(), range.start.getMonth() + direction, 1);

        if (isAfterDay(first, today) || isBeforeDay(first, startOfMonth(earliest))) {
            return null;
        }

        const last = endOfMonth(first);

        return days(first, isAfterDay(last, today) ? today : last);
    }

    if (unit === 'year') {
        const year = range.start.getFullYear() + direction;

        if (year > today.getFullYear() || year < earliest.getFullYear()) {
            return null;
        }

        return days(new Date(year, 0, 1), year === today.getFullYear() ? today : new Date(year, 11, 31));
    }

    return null;
}

/** A date field's pick: it sets that end, moving the other along if they would cross. */
export function pickDay(range: DateRange, field: 'from' | 'to', day: Date): DateRange {
    if (field === 'from') {
        return days(day, isAfterDay(day, range.end) ? day : range.end);
    }

    return days(isBeforeDay(day, range.start) ? day : range.start, day);
}
