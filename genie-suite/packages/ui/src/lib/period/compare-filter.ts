import { dateText, rangeText, spanText, weekdayName } from '../date-text';
import {
    addDays,
    endOfMonth,
    isBeforeDay,
    isSameDay,
    normalizeRange,
    parseIsoDate,
    rangeDayCount,
    toIsoDate,
} from './date-range';
import type { DateRange } from './date-range';
import { PERIOD_PRESET_LABELS, periodKind, periodText } from './period-filter';
import type { PeriodPresetId } from './period-filter';

/**
 * The Compare pill (Period and Comparison Guidelines §6): what each
 * comparison resolves to, mirroring `Compare::previousPeriod` and
 * `yearBefore` (`genie/period`, packages/genie-period), and how the pill, its menu and its hover word it. `today`
 * is the business date the server sends; it tells This Month and Year to
 * Date from a custom range.
 *
 * A rolling period (`rolling`: the last N days, which move with today, as an
 * app's URL holds them, e.g. the CDP's `period=91`) is never to date, a run
 * of whole months or a year: its period before is `previousDays`, as
 * `Compare::previousDays`, even where its days happen to start on the 1st.
 * Every helper takes `rolling` last, false by default (dates picked).
 */

/** What the period is compared with (`DashboardFilters::COMPARE_*`). */
export type CompareMode = 'previous' | 'year' | 'custom';

/** How a year back lines up: by weekday (52 weeks) or by date. */
export type CompareAlign = 'weekday' | 'date';

/** The comparisons' names: labels, so in title case (D1); the same for every period (D5). */
export const COMPARE_MODE_LABELS: Record<CompareMode, string> = {
    previous: 'Previous Period',
    year: 'Previous Year',
    custom: 'Custom Range',
};

/** Match By's choices (§6.2). */
export const COMPARE_ALIGN_LABELS: Record<CompareAlign, string> = {
    weekday: 'Day of Week',
    date: 'Exact Date',
};

function days(start: Date, end: Date): DateRange {
    return normalizeRange(start, end);
}

function shifted(range: DateRange, back: number): DateRange {
    return days(addDays(range.start, -back), addDays(range.end, -back));
}

/** Whether a range runs from a month's first day to a month's last. */
function isWholeMonths(range: DateRange): boolean {
    return range.start.getDate() === 1 && isSameDay(range.end, endOfMonth(range.end));
}

function monthCount(range: DateRange): number {
    return (
        (range.end.getFullYear() - range.start.getFullYear()) * 12 + range.end.getMonth() - range.start.getMonth() + 1
    );
}

/** `months` months earlier; a day the month lacks falls back to its last, as Carbon's subMonthsNoOverflow. */
function monthsEarlier(date: Date, months: number): Date {
    const first = new Date(date.getFullYear(), date.getMonth() - months, 1);

    return new Date(first.getFullYear(), first.getMonth(), Math.min(date.getDate(), endOfMonth(first).getDate()));
}

/** The ISO week a day falls in: its week-numbering year, week and weekday (Monday 1). */
function isoWeek(date: Date): { year: number; week: number; weekday: number } {
    const weekday = ((date.getDay() + 6) % 7) + 1;
    const thursday = addDays(date, 4 - weekday);
    const year = thursday.getFullYear();
    const dayOfYear = (Date.UTC(year, thursday.getMonth(), thursday.getDate()) - Date.UTC(year, 0, 1)) / 86_400_000;

    return { year, week: Math.floor(dayOfYear / 7) + 1, weekday };
}

/** A day by its ISO week-numbering year, week and weekday. */
function fromIsoWeek(year: number, week: number, weekday: number): Date {
    const fourth = new Date(year, 0, 4);
    const firstMonday = addDays(fourth, 1 - (((fourth.getDay() + 6) % 7) + 1));

    return addDays(firstMonday, (week - 1) * 7 + weekday - 1);
}

/**
 * Whether a period runs from a month's first day to today, as This Month
 * and Year to Date do.
 */
export function isToDate(period: DateRange, today: Date, rolling = false): boolean {
    if (rolling) {
        return false;
    }

    const range = days(period.start, period.end);

    return rangeDayCount(range) > 1 && range.start.getDate() === 1 && isSameDay(range.end, today);
}

/**
 * The match a period opens on (HITL 39): Exact Date for This Month and Year
 * to Date, Day of Week for every other (D11). Mirrors
 * `DashboardFilters::defaultAlign`.
 */
export function defaultAlign(period: DateRange, today: Date, rolling = false): CompareAlign {
    return isToDate(period, today, rolling) ? 'date' : 'weekday';
}

/**
 * Whether Previous Period would equal Previous Year, so it is not offered
 * (D8): Year to Date (past January, where This Month names it), twelve
 * whole months, a whole year.
 */
export function previousIsYear(period: DateRange, today: Date, rolling = false): boolean {
    if (rolling) {
        return false;
    }

    const range = days(period.start, period.end);

    if (isWholeMonths(range) && monthCount(range) === 12) {
        return true;
    }

    return (
        range.start.getMonth() === 0 &&
        range.start.getDate() === 1 &&
        isSameDay(range.end, today) &&
        today.getMonth() > 0
    );
}

/**
 * Previous Year (§6.2): by Day of Week the same ISO week and weekday a year
 * before (D7), week 53 (which the year before lacks) 52 weeks back (HITL
 * 40); by Exact Date
 * the same dates, 29 February meeting the 28th. A run of whole months meets
 * the same months either way.
 */
export function yearBeforeRange(period: DateRange, align: CompareAlign): DateRange {
    const range = days(period.start, period.end);

    if (align === 'date' || isWholeMonths(range)) {
        return days(monthsEarlier(range.start, 12), monthsEarlier(range.end, 12));
    }

    const { year, week, weekday } = isoWeek(range.start);
    const lastWeek = isoWeek(new Date(year - 1, 11, 28)).week;
    const start = week > lastWeek ? addDays(range.start, -52 * 7) : fromIsoWeek(year - 1, week, weekday);

    return days(start, addDays(start, rangeDayCount(range) - 1));
}

/**
 * Previous Period (§6.2). One day: the same weekday last week (D11), or the
 * day before. This Month: the same weekdays four weeks earlier, or the same
 * dates last month. A run of whole months: back by whole weeks, or as many
 * calendar months before (HITL 38). Any other range: back by whole weeks,
 * or as many days just before. Where it would equal Previous Year it is the
 * year before (D8).
 */
export function previousPeriodRange(period: DateRange, align: CompareAlign, today: Date, rolling = false): DateRange {
    const range = days(period.start, period.end);

    if (rolling) {
        return previousDays(range, align);
    }

    if (previousIsYear(range, today)) {
        return yearBeforeRange(range, align);
    }

    const count = rangeDayCount(range);

    if (align === 'date' && isWholeMonths(range)) {
        const months = monthCount(range);

        return days(monthsEarlier(range.start, months), addDays(range.start, -1));
    }

    if (isToDate(range, today)) {
        return align === 'date'
            ? days(monthsEarlier(range.start, 1), monthsEarlier(range.end, 1))
            : shifted(range, Math.max(4, Math.ceil(count / 7)) * 7);
    }

    return previousDays(range, align);
}

/**
 * The days before a rolling period (the last N days, which move with today):
 * back by whole weeks, so weekdays line up, or as many days just before.
 * Its dates are not picked, so the to-date, whole-month and year rules of
 * `previousPeriodRange` never apply. Mirrors `Compare::previousDays`.
 */
export function previousDays(period: DateRange, align: CompareAlign): DateRange {
    const range = days(period.start, period.end);
    const count = rangeDayCount(range);

    return shifted(range, align === 'weekday' ? Math.ceil(count / 7) * 7 : count);
}

/** The compare dates for `period` in a mode; a custom range is the dates picked, whatever Match By says. */
export function compareRangeFor(
    mode: CompareMode,
    period: DateRange,
    custom: DateRange,
    align: CompareAlign,
    today: Date,
    rolling = false,
): DateRange {
    switch (mode) {
        case 'custom':
            return days(custom.start, custom.end);
        case 'year':
            return yearBeforeRange(period, align);
        case 'previous':
            return previousPeriodRange(period, align, today, rolling);
    }
}

/** The comparisons the menu offers: Previous Period only where it isn't Previous Year (D8). */
export function compareModes(period: DateRange, today: Date, rolling = false): CompareMode[] {
    return previousIsYear(period, today, rolling) ? ['year', 'custom'] : ['previous', 'year', 'custom'];
}

/** The comparison a mode shows as: Previous Period, where it equals Previous Year, is Previous Year. */
export function shownMode(mode: CompareMode, period: DateRange, today: Date, rolling = false): CompareMode {
    return mode === 'previous' && previousIsYear(period, today, rolling) ? 'year' : mode;
}

/** Whether Match By changes the dates `mode` compares with; it shows only then (§6.1). */
export function matchMoves(mode: CompareMode, period: DateRange, today: Date, rolling = false): boolean {
    if (mode === 'custom') {
        return false;
    }

    const at = (align: CompareAlign) => compareRangeFor(mode, period, period, align, today, rolling);
    const [byWeekday, byDate] = [at('weekday'), at('date')];

    return toIsoDate(byWeekday.start) !== toIsoDate(byDate.start) || toIsoDate(byWeekday.end) !== toIsoDate(byDate.end);
}

/**
 * The Compare pill (§6.3): the comparison, with the match in brackets
 * where Match By applies ("Previous Year (Day of Week)"); a custom range
 * shows its dates.
 */
export function comparePillText(
    mode: CompareMode,
    period: DateRange,
    compare: DateRange,
    align: CompareAlign,
    today: Date,
    rolling = false,
): string {
    if (mode === 'custom') {
        return rangeText(compare);
    }

    const name = COMPARE_MODE_LABELS[shownMode(mode, period, today, rolling)];

    return matchMoves(mode, period, today, rolling) ? `${name} (${COMPARE_ALIGN_LABELS[align]})` : name;
}

/**
 * The Compare pill's hover (§6.3): the compared dates, where the pill
 * doesn't give them. Against Today they run to `time`, the end of the last
 * hour read ("Thu, 5 Nov 2026 to 12:00pm", HITL 39).
 */
export function compareHover(mode: CompareMode, compare: DateRange, time?: string | null): string | null {
    if (mode === 'custom') {
        return null;
    }

    return time ? `${rangeText(compare)} to ${time}` : rangeText(compare);
}

/** A Match By choice with the dates it gives, in brackets (D6): "Day of Week (7 Oct – 3 Nov 2025)". */
export function matchText(align: CompareAlign, compare: DateRange): string {
    return `${COMPARE_ALIGN_LABELS[align]} (${rangeText(compare)})`;
}

/** A period and what it is compared with, as the filters hold them. */
export interface Comparison {
    mode: CompareMode;
    align: CompareAlign;
    period: DateRange;
    compare: DateRange;
    /** The business date, which tells a preset from the same dates picked. */
    today: Date;
    /** The last N days, rolling with today: never to date or a year (`previousDays`). */
    rolling?: boolean;
}

/**
 * What the period is compared with, in a KPI line's words after "vs"
 * (§7): for a preset by its relation ("prev 28 days", "last Monday",
 * "same days last year"), for a dated period or a custom range by the
 * fewest words that date it ("Sat, 24 Oct 2026", "Aug 2026", "2024"). In
 * sentence case; "prev" only here, to save width (D3).
 */
export function comparisonPhrase({ mode, align, period, compare, today, rolling = false }: Comparison): string {
    const shown = shownMode(mode, period, today, rolling);

    if (shown === 'custom') {
        return spanText(compare);
    }

    const previous = shown === 'previous';
    const kind = periodKind(period, today);
    // "Same days" and "prev month" hold by Exact Date; by Day of Week the
    // dates moved to line up the weekdays, so the line gives them.
    const byDate = align === 'date';

    switch (kind) {
        case 'today':
        case 'yesterday':
            if (!previous) {
                return 'same day last year';
            }

            if (align === 'weekday') {
                return `last ${weekdayName(compare.start)}`;
            }

            return kind === 'today' ? 'yesterday' : 'the day before';
        case 'last-7-days':
        case 'last-28-days':
        case 'last-91-days': {
            const count = rangeDayCount(period);

            return previous ? `prev ${count} days` : `same ${count} days last year`;
        }
        case 'this-month':
            if (!byDate) {
                return spanText(compare);
            }

            return previous ? 'same days last month' : 'same days last year';
        case 'last-month':
            if (previous && !byDate) {
                return spanText(compare);
            }

            return previous ? 'prev month' : 'same month last year';
        case 'year-to-date':
            return byDate ? 'same days last year' : spanText(compare);
        case 'last-12-months':
            return 'prev 12 months';
        default:
            return spanText(compare);
    }
}

/** The KPI comparison line (§7): "vs prev 28 days", "vs Sat, 24 Oct 2026". */
export function compareLine(comparison: Comparison): string {
    return `vs ${comparisonPhrase(comparison)}`;
}

/**
 * What a chart compares, said plainly (hi-fi v1.2 Same-Store Growth Trend):
 * "Last 28 days compared with the previous 28 days.", "Today compared with
 * last Monday.", "Sep 2026 compared with the same month last year.". A
 * preset's name in sentence case; a dated period as dated.
 */
export function comparedSentence(comparison: Comparison): string {
    const kind = periodKind(comparison.period, comparison.today);
    const period =
        kind in PERIOD_PRESET_LABELS
            ? sentenceCase(PERIOD_PRESET_LABELS[kind as PeriodPresetId])
            : periodText(comparison.period, kind);
    const phrase = comparisonPhrase(comparison)
        .replace(/^prev /, 'the previous ')
        .replace(/^same /, 'the same ');

    return `${period} compared with ${phrase}.`;
}

function sentenceCase(label: string): string {
    return label.charAt(0) + label.slice(1).toLowerCase();
}

/** In place of the change where the comparison has no figures (§7.3): "No data for 2024". */
export function noComparisonText(comparison: Comparison): string {
    return `No data for ${comparisonPhrase(comparison)}`;
}

/**
 * A chart legend's name for the comparison (§8.1): as the pill, without
 * brackets; a custom range by its dates.
 */
export function comparisonName({ mode, period, compare, today, rolling = false }: Comparison): string {
    const shown = shownMode(mode, period, today, rolling);

    return shown === 'custom' ? rangeText(compare) : COMPARE_MODE_LABELS[shown];
}

/** A table column's name for the comparison (§8.2): as the legend, but "Comparison" for a custom range. */
export function comparisonColumn({ mode, period, today, rolling = false }: Comparison): string {
    const shown = shownMode(mode, period, today, rolling);

    return shown === 'custom' ? 'Comparison' : COMPARE_MODE_LABELS[shown];
}

/**
 * Where the comparison starts before the Tenant's first day with figures
 * (§7.3): "Data from 1 Jan 2025 only". Null where it has them all, or has
 * none at all.
 */
export function partialComparisonText(compare: DateRange, dataFrom: string | null | undefined): string | null {
    const first = parseIsoDate(dataFrom);

    if (!first || !isBeforeDay(compare.start, first) || isBeforeDay(compare.end, first)) {
        return null;
    }

    return `Data from ${dateText(first)} only`;
}
