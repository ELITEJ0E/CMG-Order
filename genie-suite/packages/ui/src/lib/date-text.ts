import { isSameDay, isWholeMonth } from './period/date-range';
import type { DateRange } from './period/date-range';

/**
 * The suite's moments in words (the Period and Comparison Guidelines §3): "2 Nov 2026", a single day with its weekday
 * "Mon, 2 Nov 2026" (D4), "Sep 2026", ranges with an en dash, closed within a month ("1–31 Dec 2025") and spaced
 * otherwise ("3 Jan – 31 Dec 2025", "1 Dec 2025 – 2 Nov 2026"), times as "11:42am", a moment to the second, and how
 * long ago something happened ("2 minutes ago"), as every app's top bar says when its data was last refreshed. No zero
 * padding, no repeated month or year, no full stops. The app translates "N minutes ago": pass its `__`.
 */

/** An app's translator: an English sentence with `:name` placeholders, in the reader's language. */
export type Translate = (source: string, replace?: Readonly<Record<string, string | number>>) => string;

const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'] as const;

const WEEKDAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as const;

const WEEKDAY_NAMES = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'] as const;

/** "2 Nov 2026". */
export function dateText(date: Date): string {
    return `${date.getDate()} ${MONTHS[date.getMonth()]} ${date.getFullYear()}`;
}

/** "11:42am", "9:05pm". */
export function timeText(hours: number, minutes: number): string {
    const hour = hours % 12 === 0 ? 12 : hours % 12;

    return `${hour}:${String(minutes).padStart(2, '0')}${hours < 12 ? 'am' : 'pm'}`;
}

/** "30 Oct 2026, 11:42:08am": a moment to the second, such as the last Sync. */
export function momentText(at: Date): string {
    const time = timeText(at.getHours(), at.getMinutes());
    const seconds = String(at.getSeconds()).padStart(2, '0');

    return `${dateText(at)}, ${time.slice(0, -2)}:${seconds}${time.slice(-2)}`;
}

/**
 * "2 minutes ago" (hi-fi v1.2's data status; CDP prototype v1.1 `syncAgo`): how long before `now`, in whole minutes
 * under an hour, whole hours under a day, else whole days; "just now" under a minute, and for a time ahead of `now` (a
 * clock behind the server's).
 */
export function agoText(at: Date, now: Date, translate: Translate): string {
    const minutes = Math.floor((now.getTime() - at.getTime()) / 60_000);

    if (minutes < 1) {
        return translate('just now');
    }

    if (minutes < 60) {
        return minutes === 1 ? translate('1 minute ago') : translate(':count minutes ago', { count: String(minutes) });
    }

    const hours = Math.floor(minutes / 60);

    if (hours < 24) {
        return hours === 1 ? translate('1 hour ago') : translate(':count hours ago', { count: String(hours) });
    }

    const days = Math.floor(hours / 24);

    return days === 1 ? translate('1 day ago') : translate(':count days ago', { count: String(days) });
}

/** "Mon, 2 Nov 2026": a single day, wherever one stands alone. */
export function dayText(date: Date): string {
    return `${WEEKDAYS[date.getDay()]}, ${dateText(date)}`;
}

/** "Mon": a day this week, as Ask Beely's History lists it. */
export function weekdayText(date: Date): string {
    return WEEKDAYS[date.getDay()];
}

/** "Monday": a weekday in words, as "vs last Monday" says it. */
export function weekdayName(date: Date): string {
    return WEEKDAY_NAMES[date.getDay()];
}

/** "Sep 2026". */
export function monthText(date: Date): string {
    return `${MONTHS[date.getMonth()]} ${date.getFullYear()}`;
}

/** "19 May": a day on a chart's axis. */
export function dayMonthText(date: Date): string {
    return `${date.getDate()} ${MONTHS[date.getMonth()]}`;
}

/** "Aug 25": a month on a chart's axis. */
export function shortMonthText(date: Date): string {
    return `${MONTHS[date.getMonth()]} ${String(date.getFullYear()).slice(-2)}`;
}

/** "10am", "12pm": the start of an hour on a chart. */
export function hourText(hour: number): string {
    const h = ((hour % 24) + 24) % 24;

    return `${h % 12 === 0 ? 12 : h % 12}${h < 12 ? 'am' : 'pm'}`;
}

/** A range of days; one day is one date, with its weekday (never "2 Nov 2026 – 2 Nov 2026"). */
export function rangeText({ start, end }: DateRange): string {
    if (isSameDay(start, end)) {
        return dayText(start);
    }

    if (start.getFullYear() !== end.getFullYear()) {
        return `${dateText(start)} – ${dateText(end)}`;
    }

    if (start.getMonth() === end.getMonth()) {
        return `${start.getDate()}–${dateText(end)}`;
    }

    return `${start.getDate()} ${MONTHS[start.getMonth()]} – ${dateText(end)}`;
}

/** A run of whole months: "Sep 2026", "Sep–Nov 2026", "Nov 2025 – Oct 2026". */
export function monthRangeText({ start, end }: DateRange): string {
    if (start.getFullYear() === end.getFullYear() && start.getMonth() === end.getMonth()) {
        return monthText(start);
    }

    if (start.getFullYear() !== end.getFullYear()) {
        return `${monthText(start)} – ${monthText(end)}`;
    }

    return `${MONTHS[start.getMonth()]}–${monthText(end)}`;
}

function isWholeYear({ start, end }: DateRange): boolean {
    return (
        start.getFullYear() === end.getFullYear() &&
        start.getMonth() === 0 &&
        start.getDate() === 1 &&
        end.getMonth() === 11 &&
        end.getDate() === 31
    );
}

/**
 * The least that still names a range exactly: "2025" for a whole year,
 * "Sep 2026" for a whole month, else its days ("27 Jul – 2 Aug 2026",
 * "Sat, 31 Oct 2026").
 */
export function spanText(range: DateRange): string {
    if (isWholeYear(range)) {
        return String(range.start.getFullYear());
    }

    return isWholeMonth(range) ? monthText(range.start) : rangeText(range);
}
