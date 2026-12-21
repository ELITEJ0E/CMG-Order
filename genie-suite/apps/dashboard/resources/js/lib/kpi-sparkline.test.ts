import { describe, expect, it } from 'vitest';
import { sparkOf } from '@/lib/kpi-sparkline';

const may = { startDate: '2026-05-01', endDate: '2026-05-31' };

describe('sparkOf', () => {
    it('leaves room for the days a running month has not reached', () => {
        expect(sparkOf([1, 2, 3], 'day', may)).toEqual({
            values: [1, 2, 3],
            xDomain: [0, 30],
        });
    });

    it('fills the card when the series covers every point', () => {
        const days = Array.from({ length: 31 }, (_, i) => i);

        expect(sparkOf(days, 'day', may).xDomain).toBeUndefined();
    });

    it('counts weeks back from the last day for a longer period', () => {
        // 1 Mar to 31 May: 92 days, 14 points a week.
        const spring = { startDate: '2026-03-01', endDate: '2026-05-31' };

        expect(sparkOf([1, 2], 'week', spring).xDomain).toEqual([0, 13]);
    });

    it('draws a day by the hours it traded', () => {
        const hours = Array.from({ length: 24 }, (_, hour) =>
            hour >= 10 && hour <= 21 ? hour : 0,
        );
        const day = { startDate: '2026-05-06', endDate: '2026-05-06' };

        expect(sparkOf(hours, 'hour', day)).toEqual({
            values: [10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 21],
        });
    });
});
