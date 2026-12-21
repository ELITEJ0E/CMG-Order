import { describe, expect, it } from 'vitest';
import { comparisonOf } from '@/lib/compare-filter';
import { parseIsoDate } from '@/lib/date-range';
import { metricSpark } from '@/lib/metrics';
import type { DashboardFilterState } from '@/types/dashboard';
import type { MetricData } from '@/types/generated/Shared';

const julyAgainstLastJuly: DashboardFilterState = {
    outlets: ['all-outlets'],
    channels: ['all-channels'],
    orderTypes: ['all-order-types'],
    period: 'monthly',
    startDate: '2026-07-01',
    endDate: '2026-07-31',
    compareStartDate: '2025-07-01',
    compareEndDate: '2025-07-31',
    compare: 'year',
    align: 'weekday',
};

const metric = (): MetricData => ({
    value: 1.0,
    previous: -1.4,
    series: [],
    previousSeries: [],
    context: null,
    interval: 'day',
});

describe('metricSpark', () => {
    it('labels the change with the comparison', () => {
        const spark = metricSpark(
            'sameStoreGrowth',
            metric(),
            julyAgainstLastJuly,
            {
                comparison: comparisonOf(
                    julyAgainstLastJuly,
                    parseIsoDate('2026-11-02')!,
                ),
            },
        );

        expect(spark.previousLabel).toBe('vs Jul 2025');
    });

    it('says when the comparison has no figure, and nothing without a figure', () => {
        const comparison = comparisonOf(
            julyAgainstLastJuly,
            parseIsoDate('2026-11-02')!,
        );
        const without = (value: number | null) =>
            metricSpark(
                'netSales',
                { ...metric(), value, previous: null },
                julyAgainstLastJuly,
                { comparison },
            ).noComparison;

        expect(without(1200)).toBe('No data for Jul 2025');
        expect(without(null)).toBeUndefined();
    });
});
