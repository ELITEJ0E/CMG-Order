import { describe, expect, it } from 'vitest';
import {
    filtersEqual,
    filtersHref,
    filtersToQuery,
    isFilterKey,
} from '@/lib/dashboard-filters';
import type { DashboardFilterState } from '@/types/dashboard';

const defaults: DashboardFilterState = {
    outlets: ['all-outlets'],
    channels: ['all-channels'],
    orderTypes: ['all-order-types'],
    period: 'weekly',
    startDate: '2026-11-02',
    endDate: '2026-11-08',
    compareStartDate: '2026-10-26',
    compareEndDate: '2026-11-01',
    compare: 'previous',
    align: 'weekday',
};

const july: DashboardFilterState = {
    ...defaults,
    period: 'monthly',
    startDate: '2026-07-01',
    endDate: '2026-07-31',
    compareStartDate: '2026-06-01',
    compareEndDate: '2026-06-30',
    compare: 'previous',
    align: 'weekday',
};

describe('filtersToQuery', () => {
    it('writes nothing for the defaults', () => {
        expect(filtersToQuery(defaults, defaults)).toEqual([]);
    });

    it('writes only what differs from the defaults', () => {
        expect(
            filtersToQuery({ ...defaults, outlets: ['140001'] }, defaults),
        ).toEqual(['outlets=140001']);
        expect(filtersToQuery(july, defaults)).toEqual(['period=2026-07']);
    });

    it('joins list items with readable commas', () => {
        expect(
            filtersToQuery(
                {
                    ...defaults,
                    channels: ['pos', 'grabfood'],
                    orderTypes: ['dinein'],
                },
                defaults,
            ),
        ).toEqual(['channels=pos,grabfood', 'orderTypes=dinein']);
    });

    it('writes compare=year for the previous year and a token for a custom range', () => {
        expect(
            filtersToQuery(
                {
                    ...july,
                    compare: 'year',
                    compareStartDate: '2025-07-01',
                    compareEndDate: '2025-07-31',
                },
                defaults,
            ),
        ).toEqual(['period=2026-07', 'compare=year']);
        expect(
            filtersToQuery(
                {
                    ...july,
                    compare: 'custom',
                    compareStartDate: '2026-05-01',
                    compareEndDate: '2026-05-31',
                },
                defaults,
            ),
        ).toEqual(['period=2026-07', 'compare=2026-05']);
    });

    it('writes align=date beside the comparison', () => {
        expect(
            filtersToQuery(
                { ...july, compare: 'year', align: 'date' },
                defaults,
            ),
        ).toEqual(['period=2026-07', 'compare=year', 'align=date']);
    });

    it('writes Match By only where it isn’t the period’s own (HITL 39)', () => {
        const thisMonth = {
            ...defaults,
            startDate: '2026-11-01',
            endDate: '2026-11-08',
        };

        expect(
            filtersToQuery({ ...thisMonth, align: 'date' }, defaults),
        ).toEqual(['period=2026-11-01..2026-11-08']);
        expect(
            filtersToQuery({ ...thisMonth, align: 'weekday' }, defaults),
        ).toEqual(['period=2026-11-01..2026-11-08', 'align=weekday']);
        expect(filtersToQuery({ ...july, align: 'weekday' })).toEqual([
            'period=2026-07',
            'align=weekday',
        ]);
    });
});

describe('filtersHref', () => {
    it('is a bare path for the defaults', () => {
        expect(filtersHref('/sales', defaults, defaults)).toBe('/sales');
        expect(filtersHref('/sales', null)).toBe('/sales');
    });

    it('keeps the page’s own query and replaces only the filter keys', () => {
        expect(
            filtersHref(
                '/outlet?id=140001&tab=operations&period=2026-06&preview=item%3ADRK-002',
                { ...july, channels: ['pos'] },
                defaults,
            ),
        ).toBe(
            '/outlet?id=140001&tab=operations&preview=item%3ADRK-002&period=2026-07&channels=pos',
        );
    });

    it('drops the long form of an older link', () => {
        expect(
            filtersHref(
                '/sales?outlets%5B%5D=1&period=monthly&startDate=2026-07-01&endDate=2026-07-31&compareStartDate=2026-06-01&compareEndDate=2026-06-30',
                july,
                defaults,
            ),
        ).toBe('/sales?period=2026-07');
    });

    it('leaves links that are not paths alone', () => {
        expect(filtersHref('#', july, defaults)).toBe('#');
        expect(filtersHref('https://example.com', july, defaults)).toBe(
            'https://example.com',
        );
    });
});

describe('isFilterKey', () => {
    it('knows the short and the long keys, with or without brackets', () => {
        expect(isFilterKey('period')).toBe(true);
        expect(isFilterKey('outlets[]')).toBe(true);
        expect(isFilterKey('channels[0]')).toBe(true);
        expect(isFilterKey('compareEndDate')).toBe(true);
        expect(isFilterKey('id')).toBe(false);
        expect(isFilterKey('preview')).toBe(false);
    });
});

describe('filtersEqual', () => {
    it('compares every key', () => {
        expect(filtersEqual(defaults, { ...defaults })).toBe(true);
        expect(filtersEqual(defaults, july)).toBe(false);
    });
});
