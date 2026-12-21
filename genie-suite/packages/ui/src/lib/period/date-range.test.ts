import { describe, expect, it } from 'vitest';
import { normalizeRange, parseIsoDate, rangeDayCount, toIsoDate } from './date-range';

function day(value: string): Date {
    return parseIsoDate(value)!;
}

describe('parseIsoDate', () => {
    it('reads a real date as a local midnight', () => {
        expect(toIsoDate(day('2026-02-28'))).toBe('2026-02-28');
        expect(day('2026-02-28').getHours()).toBe(0);
    });

    it('rejects anything else', () => {
        expect(parseIsoDate('2026-02-30')).toBeNull();
        expect(parseIsoDate('28/02/2026')).toBeNull();
        expect(parseIsoDate(null)).toBeNull();
    });
});

describe('normalizeRange', () => {
    it('puts the earlier day first and counts both ends', () => {
        const range = normalizeRange(day('2026-07-10'), day('2026-07-01'));

        expect(toIsoDate(range.start)).toBe('2026-07-01');
        expect(toIsoDate(range.end)).toBe('2026-07-10');
        expect(rangeDayCount(range)).toBe(10);
    });
});
