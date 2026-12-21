import { describe, expect, it } from 'vitest';
import { agoText, dateText, dayText, momentText, monthRangeText, rangeText, spanText, timeText } from './date-text';
import type { Translate } from './date-text';
import { parseIsoDate } from './period/date-range';

/** A translator that only fills in the placeholders, as English reads. */
const translate: Translate = (text, params = {}) =>
    text.replace(/:(\w+)/g, (match, key) => String(params[key] ?? match));

function day(value: string): Date {
    return parseIsoDate(value)!;
}

function range(start: string, end: string) {
    return { start: day(start), end: day(end) };
}

describe('date text (Guidelines §3)', () => {
    it('writes a date, and a single day with its weekday', () => {
        expect(dateText(day('2026-11-02'))).toBe('2 Nov 2026');
        expect(dayText(day('2026-11-02'))).toBe('Mon, 2 Nov 2026');
    });

    it('writes a time in 12 hours, lowercase, no space', () => {
        expect(timeText(11, 42)).toBe('11:42am');
        expect(timeText(0, 5)).toBe('12:05am');
        expect(timeText(12, 0)).toBe('12:00pm');
        expect(timeText(21, 7)).toBe('9:07pm');
    });

    it('writes a range without repeating its month or year', () => {
        expect(rangeText(range('2025-12-01', '2025-12-31'))).toBe('1–31 Dec 2025');
        expect(rangeText(range('2025-01-03', '2025-12-31'))).toBe('3 Jan – 31 Dec 2025');
        expect(rangeText(range('2025-12-01', '2026-11-02'))).toBe('1 Dec 2025 – 2 Nov 2026');
    });

    it('writes one day as one date, never a range', () => {
        expect(rangeText(range('2026-11-02', '2026-11-02'))).toBe('Mon, 2 Nov 2026');
    });

    it('writes a run of months', () => {
        expect(monthRangeText(range('2026-09-01', '2026-11-30'))).toBe('Sep–Nov 2026');
        expect(monthRangeText(range('2025-11-01', '2026-10-31'))).toBe('Nov 2025 – Oct 2026');
        expect(monthRangeText(range('2026-09-01', '2026-09-30'))).toBe('Sep 2026');
    });

    it('names a span by the least that is still exact', () => {
        expect(spanText(range('2024-01-01', '2024-12-31'))).toBe('2024');
        expect(spanText(range('2026-08-01', '2026-08-31'))).toBe('Aug 2026');
        expect(spanText(range('2026-07-27', '2026-08-02'))).toBe('27 Jul – 2 Aug 2026');
    });
});

describe('momentText', () => {
    it('writes a moment to the second, as the Guidelines write a time', () => {
        expect(momentText(new Date(2026, 9, 30, 11, 42, 8))).toBe('30 Oct 2026, 11:42:08am');
        expect(momentText(new Date(2026, 9, 30, 0, 5, 30))).toBe('30 Oct 2026, 12:05:30am');
    });
});

describe('agoText', () => {
    const now = new Date(2026, 9, 30, 12, 0, 0);
    const before = (ms: number) => new Date(now.getTime() - ms);

    it('says just now under a minute, and for a time ahead', () => {
        expect(agoText(before(59_000), now, translate)).toBe('just now');
        expect(agoText(before(-5_000), now, translate)).toBe('just now');
    });

    it('counts whole minutes, hours, then days', () => {
        expect(agoText(before(60_000), now, translate)).toBe('1 minute ago');
        expect(agoText(before(150_000), now, translate)).toBe('2 minutes ago');
        expect(agoText(before(59 * 60_000), now, translate)).toBe('59 minutes ago');
        expect(agoText(before(60 * 60_000), now, translate)).toBe('1 hour ago');
        expect(agoText(before(23.9 * 3_600_000), now, translate)).toBe('23 hours ago');
        expect(agoText(before(24 * 3_600_000), now, translate)).toBe('1 day ago');
        expect(agoText(before(72 * 3_600_000), now, translate)).toBe('3 days ago');
    });
});
