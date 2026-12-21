import { parseIsoDate, toIsoDate } from './date-range';

/**
 * A date range as one URL value, the shortest that fits: `2026-07-14` (a day),
 * `2026-07` (a whole month) or `2026-07-13..2026-07-19`. Same as `PeriodToken`.
 */
export function formatPeriodToken(start: string, end: string): string {
    if (start === end) {
        return start;
    }

    const first = parseIsoDate(start);

    if (first && first.getDate() === 1) {
        const lastOfMonth = new Date(first.getFullYear(), first.getMonth() + 1, 0);

        if (toIsoDate(lastOfMonth) === end) {
            return start.slice(0, 7);
        }
    }

    return `${start}..${end}`;
}
