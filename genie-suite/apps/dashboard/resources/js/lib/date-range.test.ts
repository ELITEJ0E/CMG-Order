import { describe, expect, it } from 'vitest';
import {
    compareRangeFromFilters,
    filtersFromRange,
    parseIsoDate,
    toIsoDate,
} from '@/lib/date-range';
import type { DashboardFilterState } from '@/types/dashboard';

function day(value: string): Date {
    return parseIsoDate(value)!;
}

describe('filtersFromRange', () => {
    it('names a day, an ISO week, a whole month, else custom', () => {
        const period = (start: string, end: string) =>
            filtersFromRange({ start: day(start), end: day(end) }).period;

        expect(period('2026-07-14', '2026-07-14')).toBe('daily');
        expect(period('2026-07-13', '2026-07-19')).toBe('weekly');
        expect(period('2026-07-01', '2026-07-31')).toBe('monthly');
        expect(period('2026-07-14', '2026-07-20')).toBe('custom');
    });
});

describe('compareRangeFromFilters', () => {
    it('reads the compare dates, else takes as many days just before', () => {
        const filters = {
            startDate: '2026-07-11',
            endDate: '2026-07-20',
        } as DashboardFilterState;

        const before = compareRangeFromFilters(filters);

        expect([toIsoDate(before.start), toIsoDate(before.end)]).toEqual([
            '2026-07-01',
            '2026-07-10',
        ]);

        const chosen = compareRangeFromFilters({
            ...filters,
            compareStartDate: '2025-07-11',
            compareEndDate: '2025-07-20',
        });

        expect(toIsoDate(chosen.start)).toBe('2025-07-11');
    });
});
