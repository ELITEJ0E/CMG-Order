import { describe, expect, it } from 'vitest';
import type { DateRange } from './date-range';
import { parseIsoDate, toIsoDate } from './date-range';
import {
    periodHover,
    periodKind,
    periodPhrase,
    periodPresetRange,
    periodText,
    pickDay,
    stepPeriod,
    stepUnit,
} from './period-filter';
import type { PeriodPresetId } from './period-filter';

const today = parseIsoDate('2026-11-06')!;
const earliest = parseIsoDate('2021-01-01')!;

function range(start: string, end: string): DateRange {
    return { start: parseIsoDate(start)!, end: parseIsoDate(end)! };
}

function iso(r: DateRange | null): [string, string] | null {
    return r ? [toIsoDate(r.start), toIsoDate(r.end)] : null;
}

describe('periodPresetRange', () => {
    it('ends each rolling range today', () => {
        expect(iso(periodPresetRange('today', today))).toEqual(['2026-11-06', '2026-11-06']);
        expect(iso(periodPresetRange('yesterday', today))).toEqual(['2026-11-05', '2026-11-05']);
        expect(iso(periodPresetRange('last-7-days', today))).toEqual(['2026-10-31', '2026-11-06']);
        expect(iso(periodPresetRange('last-28-days', today))).toEqual(['2026-10-10', '2026-11-06']);
        expect(iso(periodPresetRange('last-91-days', today))).toEqual(['2026-08-08', '2026-11-06']);
    });

    it('cuts calendar ranges at today', () => {
        expect(iso(periodPresetRange('this-month', today))).toEqual(['2026-11-01', '2026-11-06']);
        expect(iso(periodPresetRange('last-month', today))).toEqual(['2026-10-01', '2026-10-31']);
        expect(iso(periodPresetRange('year-to-date', today))).toEqual(['2026-01-01', '2026-11-06']);
        expect(iso(periodPresetRange('last-12-months', today))).toEqual(['2025-11-01', '2026-10-31']);
    });
});

describe('periodKind', () => {
    it('finds a preset first', () => {
        expect(periodKind(range('2026-10-10', '2026-11-06'), today)).toBe('last-28-days');
        expect(periodKind(range('2026-10-01', '2026-10-31'), today)).toBe('last-month');
    });

    it('then a day, a whole month or a whole year', () => {
        expect(periodKind(range('2026-07-14', '2026-07-14'), today)).toBe('day');
        expect(periodKind(range('2026-07-01', '2026-07-31'), today)).toBe('month');
        expect(periodKind(range('2025-01-01', '2025-12-31'), today)).toBe('year');
        expect(periodKind(range('2026-07-03', '2026-07-19'), today)).toBe('custom');
    });
});

describe('periodText', () => {
    it('names a day, a month, a year or the days (§5.2)', () => {
        expect(periodText(range('2026-10-31', '2026-10-31'), 'day')).toBe('Sat, 31 Oct 2026');
        expect(periodText(range('2026-09-01', '2026-09-30'), 'month')).toBe('Sep 2026');
        expect(periodText(range('2025-01-01', '2025-12-31'), 'year')).toBe('2025');
        expect(periodText(range('2026-08-03', '2026-08-09'), 'custom')).toBe('3–9 Aug 2026');
    });
});

describe('periodHover', () => {
    const now = parseIsoDate('2026-11-02')!;
    const hover = (id: PeriodPresetId, time?: string) => periodHover(periodPresetRange(id, now), id, time);

    it('gives the dates a preset stands for, once (§5.2)', () => {
        expect(hover('today', '11:42am')).toBe('Mon, 2 Nov 2026 to 11:42am');
        expect(hover('today')).toBe('Mon, 2 Nov 2026');
        expect(hover('yesterday')).toBe('Sun, 1 Nov 2026');
        expect(hover('last-7-days')).toBe('27 Oct – 2 Nov 2026');
        expect(hover('last-28-days')).toBe('6 Oct – 2 Nov 2026');
        expect(hover('last-91-days')).toBe('4 Aug – 2 Nov 2026');
        expect(hover('this-month')).toBe('1–2 Nov 2026');
        expect(hover('last-month')).toBe('1–31 Oct 2026');
        expect(hover('year-to-date')).toBe('1 Jan – 2 Nov 2026');
        expect(hover('last-12-months')).toBe('Nov 2025 – Oct 2026');
    });

    it('dates a month or a year, and nothing the pill already dates', () => {
        expect(periodHover(range('2026-09-01', '2026-09-30'), 'month')).toBe('1–30 Sep 2026');
        expect(periodHover(range('2025-01-01', '2025-12-31'), 'year')).toBe('1 Jan – 31 Dec 2025');
        expect(periodHover(range('2026-10-31', '2026-10-31'), 'day')).toBeNull();
        expect(periodHover(range('2026-08-03', '2026-08-09'), 'custom')).toBeNull();
    });
});

describe('stepPeriod', () => {
    it('steps only days, months and years', () => {
        expect(stepUnit('today')).toBe('day');
        expect(stepUnit('this-month')).toBe('month');
        expect(stepUnit('year-to-date')).toBe('year');
        expect(stepUnit('last-28-days')).toBeNull();
        expect(stepUnit('custom')).toBeNull();
    });

    it('moves a day, never past today', () => {
        const day = range('2026-11-05', '2026-11-05');

        expect(iso(stepPeriod(day, -1, today, earliest))).toEqual(['2026-11-04', '2026-11-04']);
        expect(iso(stepPeriod(day, 1, today, earliest))).toEqual(['2026-11-06', '2026-11-06']);
        expect(stepPeriod(range('2026-11-06', '2026-11-06'), 1, today, earliest)).toBeNull();
        expect(stepPeriod(range('2021-01-01', '2021-01-01'), -1, today, earliest)).toBeNull();
    });

    it('moves a month, the current one ending today', () => {
        const october = range('2026-10-01', '2026-10-31');

        expect(iso(stepPeriod(october, 1, today, earliest))).toEqual(['2026-11-01', '2026-11-06']);
        expect(iso(stepPeriod(range('2026-11-01', '2026-11-06'), -1, today, earliest))).toEqual([
            '2026-10-01',
            '2026-10-31',
        ]);
        expect(stepPeriod(range('2026-11-01', '2026-11-06'), 1, today, earliest)).toBeNull();
    });

    it('moves a year, the current one to date', () => {
        expect(iso(stepPeriod(range('2026-01-01', '2026-11-06'), -1, today, earliest))).toEqual([
            '2025-01-01',
            '2025-12-31',
        ]);
        expect(iso(stepPeriod(range('2025-01-01', '2025-12-31'), 1, today, earliest))).toEqual([
            '2026-01-01',
            '2026-11-06',
        ]);
        expect(stepPeriod(range('2021-01-01', '2021-12-31'), -1, today, earliest)).toBeNull();
    });

    it('does not step a rolling or custom range', () => {
        expect(stepPeriod(range('2026-08-15', '2026-11-06'), -1, today, earliest)).toBeNull();
    });
});

describe('pickDay', () => {
    const july = range('2026-07-03', '2026-07-19');

    it('sets the field it edits', () => {
        expect(iso(pickDay(july, 'from', parseIsoDate('2026-07-01')!))).toEqual(['2026-07-01', '2026-07-19']);
        expect(iso(pickDay(july, 'to', parseIsoDate('2026-07-25')!))).toEqual(['2026-07-03', '2026-07-25']);
    });

    it('moves the other end along when they would cross', () => {
        expect(iso(pickDay(july, 'from', parseIsoDate('2026-08-02')!))).toEqual(['2026-08-02', '2026-08-02']);
        expect(iso(pickDay(july, 'to', parseIsoDate('2026-06-30')!))).toEqual(['2026-06-30', '2026-06-30']);
    });
});

describe('periodPhrase', () => {
    const today = parseIsoDate('2026-11-12')!;
    const phrase = (start: string, end: string) =>
        periodPhrase({ start: parseIsoDate(start)!, end: parseIsoDate(end)! }, today);

    it('ends a sentence with the period', () => {
        expect(phrase('2026-11-12', '2026-11-12')).toBe('today');
        expect(phrase('2026-10-16', '2026-11-12')).toBe('in the last 28 days');
        expect(phrase('2026-11-01', '2026-11-12')).toBe('this month');
        expect(phrase('2026-01-01', '2026-11-12')).toBe('in the year to date');
        expect(phrase('2026-03-04', '2026-03-04')).toBe('on 4 Mar 2026');
        expect(phrase('2026-09-01', '2026-09-30')).toBe('in Sep 2026');
        expect(phrase('2020-03-02', '2020-03-08')).toBe('in 2–8 Mar 2020');
    });
});
