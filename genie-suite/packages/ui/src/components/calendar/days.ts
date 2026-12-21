/**
 * Days as the calendar and the date field count them: local midnights, written `YYYY-MM-DD` for a form and DD/MM/YYYY
 * for staff (CDP prototype v1.1 `kit-fields.js` `fmtD`).
 */

function pad(value: number): string {
    return String(value).padStart(2, '0');
}

/** "2026-12-07": the day as a form holds it, and as days compare. */
export function isoDay(day: Date): string {
    return `${day.getFullYear()}-${pad(day.getMonth() + 1)}-${pad(day.getDate())}`;
}

/** The local midnight of a `YYYY-MM-DD` day, or null for anything else (an empty field, a day no month has). */
export function parseIsoDay(value: string | null | undefined): Date | null {
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value ?? '');

    return match ? validDay(Number(match[1]), Number(match[2]), Number(match[3])) : null;
}

/** "07/12/2026", as staff read and type a day. */
export function dmyText(day: Date): string {
    return `${pad(day.getDate())}/${pad(day.getMonth() + 1)}/${day.getFullYear()}`;
}

/**
 * A day typed as DD/MM/YYYY: one or two digits for the day and month, four for the year, apart by a slash, a dot or a
 * dash ("7/12/2026", "07.12.2026"). Null for anything else, and for a day no month has (31/02/2026).
 */
export function parseDmy(text: string): Date | null {
    const match = /^\s*(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})\s*$/.exec(text);

    return match ? validDay(Number(match[3]), Number(match[2]), Number(match[1])) : null;
}

function validDay(year: number, month: number, date: number): Date | null {
    const day = new Date(year, month - 1, date);

    return day.getFullYear() === year && day.getMonth() === month - 1 && day.getDate() === date ? day : null;
}

export function sameDay(a: Date, b: Date): boolean {
    return isoDay(a) === isoDay(b);
}

export function addDays(day: Date, days: number): Date {
    return new Date(day.getFullYear(), day.getMonth(), day.getDate() + days);
}

/** The same day some months on, or the month's last day when it is shorter (31 Jan, a month on: 28 Feb). */
export function addMonths(day: Date, months: number): Date {
    const last = new Date(day.getFullYear(), day.getMonth() + months + 1, 0).getDate();

    return new Date(day.getFullYear(), day.getMonth() + months, Math.min(day.getDate(), last));
}

/** The day kept inside min and max. */
export function clampDay(day: Date, min: Date | null, max: Date | null): Date {
    if (min && isoDay(day) < isoDay(min)) {
        return new Date(min.getFullYear(), min.getMonth(), min.getDate());
    }

    if (max && isoDay(day) > isoDay(max)) {
        return new Date(max.getFullYear(), max.getMonth(), max.getDate());
    }

    return day;
}

/** A calendar page: six weeks from the Sunday on or before the month's first day. */
export function monthGrid(year: number, month: number): Date[] {
    const first = new Date(year, month, 1);

    return Array.from({ length: 42 }, (_, index) => addDays(first, index - first.getDay()));
}
