import { describe, expect, it } from 'vitest';
import {
    axisLabel,
    daysBetween,
    monthLabel,
    onPoints,
    pointInProgress,
    pointLabel,
    pointName,
    pointTicks,
    tradedSpan,
    trendPoints,
    valueAxis,
} from '@/lib/trend-chart';

describe('daysBetween', () => {
    it('lists every day, both ends included, across a month end', () => {
        expect(daysBetween('2026-06-29', '2026-07-02')).toEqual([
            '2026-06-29',
            '2026-06-30',
            '2026-07-01',
            '2026-07-02',
        ]);
    });

    it('is empty for a reversed or broken range', () => {
        expect(daysBetween('2026-07-02', '2026-07-01')).toEqual([]);
        expect(daysBetween('', '2026-07-01')).toEqual([]);
    });
});

describe('trendPoints', () => {
    it("draws a day's 24 hours", () => {
        const hours = trendPoints('2026-11-05', '2026-11-05', 'hour');

        expect(hours).toHaveLength(24);
        expect(hours[10]).toEqual({
            start: '2026-11-05',
            end: '2026-11-05',
            hour: 10,
        });
    });

    it('draws every day up to a month', () => {
        expect(trendPoints('2026-07-01', '2026-07-31', 'day')).toHaveLength(31);
    });

    it('counts weeks back from the last day, the first week short', () => {
        const weeks = trendPoints('2026-05-04', '2026-07-01', 'week');

        expect(weeks).toHaveLength(9);
        expect(weeks[0]).toEqual({
            start: '2026-05-04',
            end: '2026-05-06',
            hour: null,
        });
        expect(weeks[8]).toEqual({
            start: '2026-06-25',
            end: '2026-07-01',
            hour: null,
        });
    });

    it("cuts the calendar's months and years to the period", () => {
        const months = trendPoints('2026-01-15', '2026-04-10', 'month');

        expect(months.map(({ start, end }) => [start, end])).toEqual([
            ['2026-01-15', '2026-01-31'],
            ['2026-02-01', '2026-02-28'],
            ['2026-03-01', '2026-03-31'],
            ['2026-04-01', '2026-04-10'],
        ]);
        expect(
            trendPoints('2024-07-01', '2026-06-30', 'year').map(
                ({ start }) => start,
            ),
        ).toEqual(['2024-07-01', '2025-01-01', '2026-01-01']);
    });

    it('is empty for a broken range', () => {
        expect(trendPoints('2026-07-02', '2026-07-01', 'day')).toEqual([]);
    });
});

describe('onPoints', () => {
    it('lines a series up by position, null past its end', () => {
        expect(onPoints([1, 2], 4)).toEqual([1, 2, null, null]);
    });
});

describe('tradedSpan', () => {
    it('runs from the first to the last figure on any line', () => {
        expect(
            tradedSpan([
                [0, 0, 3, 0, 0],
                [0, 1, 0, 2, 0],
            ]),
        ).toEqual([1, 3]);
    });

    it('is null with nothing but zeros', () => {
        expect(tradedSpan([[0, 0, null]])).toBeNull();
    });
});

describe('pointInProgress', () => {
    const july = trendPoints('2026-07-01', '2026-07-31', 'week');

    it('finds the point today is in', () => {
        // Weeks back from the 31st: 1–3, 4–10, 11–17, 18–24, 25–31.
        expect(pointInProgress(july, '2026-07-20')).toBe(3);
        expect(pointInProgress(july, '2026-08-02')).toBeNull();
        expect(pointInProgress(july, null)).toBeNull();
    });

    it("finds today's last hour read", () => {
        const hours = trendPoints('2026-11-05', '2026-11-05', 'hour');

        expect(pointInProgress(hours, '2026-11-05', 11)).toBe(11);
        expect(pointInProgress(hours, '2026-11-06', 11)).toBeNull();
    });
});

describe('valueAxis', () => {
    it('frames a total around its values, not from zero (hi-fi v1.2)', () => {
        const axis = valueAxis([12_000, 27_500]);

        expect(axis.ticks).toEqual([10_000, 15_000, 20_000, 25_000, 30_000]);
        expect(axis.min).toBe(10_000);
        expect(axis.max).toBe(30_000);
    });

    it('frames a time or a rate around its values', () => {
        const axis = valueAxis([240, 300]);

        expect(axis.min).toBeGreaterThan(0);
        expect(axis.min).toBeLessThanOrEqual(240);
        expect(axis.max).toBeGreaterThanOrEqual(300);
    });

    it('keeps a flat line inside its band', () => {
        const axis = valueAxis([500, 500]);

        expect(axis.min).toBeLessThan(500);
        expect(axis.max).toBeGreaterThan(500);
    });

    it('still has a scale with nothing but zeros', () => {
        const axis = valueAxis([0, 0]);

        expect(axis.min).toBe(0);
        expect(axis.max).toBeGreaterThan(axis.min);
    });
});

describe('axisLabel', () => {
    it('reads short, as drawn', () => {
        expect(axisLabel('currency', 5_500_000)).toBe('RM 5.5M');
        expect(axisLabel('currency', 30_000)).toBe('RM 30k');
        expect(axisLabel('currency', 0)).toBe('RM 0');
        expect(axisLabel('count', 1_200)).toBe('1.2k');
        expect(axisLabel('percent', 45)).toBe('45%');
        expect(axisLabel('percent', 2.5)).toBe('2.5%');
        expect(axisLabel('duration', 270)).toBe('4:30');
    });
});

describe('pointTicks', () => {
    it('labels every week of a month when every day does not fit', () => {
        const july = trendPoints('2026-07-01', '2026-07-31', 'day');

        expect(pointTicks(july, 'day', 8)).toEqual([0, 7, 14, 21, 28]);
    });

    it('labels every point of a short run', () => {
        const week = trendPoints('2026-07-01', '2026-07-07', 'day');

        expect(pointTicks(week, 'day', 8)).toEqual([0, 1, 2, 3, 4, 5, 6]);
    });

    it("labels every third hour of a day on a phone's width", () => {
        const hours = trendPoints('2026-11-05', '2026-11-05', 'hour');

        expect(pointTicks(hours.slice(10, 22), 'hour', 4)).toEqual([
            0, 3, 6, 9,
        ]);
    });

    it('labels every quarter of three years by the month', () => {
        const months = trendPoints('2024-01-01', '2026-12-31', 'month');

        expect(pointTicks(months, 'month', 12)).toEqual([
            0, 3, 6, 9, 12, 15, 18, 21, 24, 27, 30, 33,
        ]);
    });
});

describe('pointLabel and pointName', () => {
    it('labels the axis short and names the point in full', () => {
        const [hour] = trendPoints('2026-11-05', '2026-11-05', 'hour').slice(
            10,
        );
        const [week] = trendPoints('2026-07-27', '2026-08-02', 'week');
        const [month] = trendPoints('2026-09-01', '2026-09-30', 'month');
        const [year] = trendPoints('2025-01-01', '2025-12-31', 'year');

        expect(pointLabel(hour, 'hour')).toBe('10am');
        expect(pointName(hour)).toBe('10am–11am, Thu, 5 Nov 2026');
        expect(pointLabel(week, 'week')).toBe('27 Jul');
        expect(pointName(week)).toBe('27 Jul – 2 Aug 2026');
        expect(pointLabel(month, 'month')).toBe('Sep 26');
        expect(pointName(month)).toBe('Sep 2026');
        expect(pointLabel(year, 'year')).toBe('2025');
        expect(pointName(year)).toBe('2025');
    });

    it('names an hour after noon and the last hour of the day', () => {
        const hours = trendPoints('2026-11-05', '2026-11-05', 'hour');

        expect(pointName(hours[12])).toBe('12pm–1pm, Thu, 5 Nov 2026');
        expect(pointName(hours[23])).toBe('11pm–12am, Thu, 5 Nov 2026');
    });
});

describe('monthLabel', () => {
    it('names a month on the axis', () => {
        expect(monthLabel('2025-08-01')).toBe('Aug 25');
    });
});
