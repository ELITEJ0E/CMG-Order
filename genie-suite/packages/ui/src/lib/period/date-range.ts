/**
 * Days and ranges of days, as the Period and Compare filters and the
 * calendar use them. Every date is a local midnight; a range's end is the
 * end of its last day.
 */
export interface DateRange {
    start: Date;
    end: Date;
}

export const MONTH_LABELS = [
    'January',
    'February',
    'March',
    'April',
    'May',
    'June',
    'July',
    'August',
    'September',
    'October',
    'November',
    'December',
] as const;

export const DAY_LABELS = ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'] as const;

/** The calendar's first year, when the Tenant's first day with figures is unknown. */
export const CALENDAR_MIN_YEAR = 2021;

export function startOfDay(date: Date): Date {
    return new Date(date.getFullYear(), date.getMonth(), date.getDate());
}

function endOfDay(date: Date): Date {
    return new Date(date.getFullYear(), date.getMonth(), date.getDate(), 23, 59, 59, 999);
}

export function addDays(date: Date, days: number): Date {
    const next = new Date(date);
    next.setDate(next.getDate() + days);

    return startOfDay(next);
}

export function isSameDay(a: Date, b: Date): boolean {
    return a.getFullYear() === b.getFullYear() && a.getMonth() === b.getMonth() && a.getDate() === b.getDate();
}

export function isBeforeDay(a: Date, b: Date): boolean {
    return startOfDay(a).getTime() < startOfDay(b).getTime();
}

export function isAfterDay(a: Date, b: Date): boolean {
    return startOfDay(a).getTime() > startOfDay(b).getTime();
}

/** The range from the earlier day to the later, whichever order they come in. */
export function normalizeRange(start: Date, end: Date): DateRange {
    if (isAfterDay(start, end)) {
        return { start: startOfDay(end), end: endOfDay(start) };
    }

    return { start: startOfDay(start), end: endOfDay(end) };
}

export function rangeDayCount(range: DateRange): number {
    const start = startOfDay(range.start).getTime();
    const end = startOfDay(range.end).getTime();

    return Math.round((end - start) / (1000 * 60 * 60 * 24)) + 1;
}

export function startOfMonth(date: Date): Date {
    return new Date(date.getFullYear(), date.getMonth(), 1);
}

export function endOfMonth(date: Date): Date {
    return new Date(date.getFullYear(), date.getMonth() + 1, 0);
}

/** Whether a range is one whole calendar month. */
export function isWholeMonth(range: DateRange): boolean {
    return range.start.getDate() === 1 && isSameDay(range.end, endOfMonth(range.start));
}

export function toIsoDate(date: Date): string {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');

    return `${year}-${month}-${day}`;
}

/** A YYYY-MM-DD date as a local midnight, or null when it is not a real date. */
export function parseIsoDate(value: string | null | undefined): Date | null {
    if (!value || !/^\d{4}-\d{2}-\d{2}$/.test(value)) {
        return null;
    }

    const [year, month, day] = value.split('-').map(Number);
    const parsed = new Date(year, month - 1, day);

    if (parsed.getFullYear() !== year || parsed.getMonth() !== month - 1 || parsed.getDate() !== day) {
        return null;
    }

    return startOfDay(parsed);
}
