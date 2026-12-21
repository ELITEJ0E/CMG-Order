import type { AnalyticsPeriod } from '@/types/cdp';

/**
 * The server's period (`Period::toArray()`) on as-of Mon, 2 Nov 2026: the last 28 days on Previous Period, unless told
 * otherwise. Pass only what a test reads differently.
 */
export function periodOf(over: Partial<AnalyticsPeriod> = {}): AnalyticsPeriod {
    return {
        days: 28,
        today: '2026-11-02',
        start: '2026-10-06',
        end: '2026-11-02',
        cut: false,
        firstDay: '2024-01-01',
        dayBefore: '2026-10-05',
        previous: { start: '2026-09-08', end: '2026-10-05' },
        compare: { mode: 'previous', align: 'weekday', start: '2026-09-08', end: '2026-10-05' },
        query: {},
        interval: 'week',
        points: [],
        ...over,
    };
}

/**
 * 13–23 Oct 2026 picked, compared with the same days last year by Exact Date: a period whose links must carry all three
 * of its params, and whose caption names the year's dates.
 */
export function pickedLastYear(): AnalyticsPeriod {
    return periodOf({
        days: 11,
        start: '2026-10-13',
        end: '2026-10-23',
        dayBefore: '2025-10-23',
        previous: { start: '2025-10-13', end: '2025-10-23' },
        compare: { mode: 'year', align: 'date', start: '2025-10-13', end: '2025-10-23' },
        query: { period: '2026-10-13..2026-10-23', compare: 'year', align: 'date' },
        interval: 'day',
    });
}

/** `pickedLastYear()`'s params, as a link's search should carry them (in any order). */
export const PICKED_LAST_YEAR = { period: '2026-10-13..2026-10-23', compare: 'year', align: 'date' };

/** A link's params, to compare with `PICKED_LAST_YEAR` whatever their order. */
export function paramsOf(href: string | null | undefined): Record<string, string> {
    return Object.fromEntries(new URL(href ?? '', 'http://cdp.invalid').searchParams);
}
