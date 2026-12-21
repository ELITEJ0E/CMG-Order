import { describe, expect, it } from 'vitest';
import { nextSort, sortRows } from './table-sort';

describe('nextSort', () => {
    it('ranks a new column highest first', () => {
        expect(nextSort(null, 'orders', null)).toEqual({
            key: 'orders',
            direction: 'desc',
        });
    });

    it("keeps the table's own direction for its ranked column", () => {
        const ranked = { key: 'fulfillmentRate', direction: 'asc' } as const;

        expect(
            nextSort(
                { key: 'orders', direction: 'desc' },
                'fulfillmentRate',
                ranked,
            ),
        ).toEqual(ranked);
    });

    it('reverses the ranked column', () => {
        expect(
            nextSort({ key: 'orders', direction: 'desc' }, 'orders', null),
        ).toEqual({ key: 'orders', direction: 'asc' });
        expect(
            nextSort({ key: 'orders', direction: 'asc' }, 'orders', null),
        ).toEqual({ key: 'orders', direction: 'desc' });
    });
});

describe('sortRows', () => {
    const rows = [
        { name: 'a', v: 2 },
        { name: 'b', v: null },
        { name: 'c', v: 5 },
        { name: 'd', v: 2 },
    ];
    const names = (sorted: typeof rows) => sorted.map((row) => row.name);

    it('sorts highest first with blanks last', () => {
        expect(names(sortRows(rows, (row) => row.v, 'desc'))).toEqual([
            'c',
            'a',
            'd',
            'b',
        ]);
    });

    it('sorts lowest first with blanks still last', () => {
        expect(names(sortRows(rows, (row) => row.v, 'asc'))).toEqual([
            'a',
            'd',
            'c',
            'b',
        ]);
    });

    it('leaves the given rows as they were', () => {
        sortRows(rows, (row) => row.v, 'asc');

        expect(names(rows)).toEqual(['a', 'b', 'c', 'd']);
    });

    it('sorts names A to Z and Z to A, blanks last', () => {
        const rows = [{ r: 'South' }, { r: null }, { r: 'Central' }];
        const region = (row: { r: string | null }) => row.r;

        expect(sortRows(rows, region, 'asc').map((row) => row.r)).toEqual([
            'Central',
            'South',
            null,
        ]);
        expect(sortRows(rows, region, 'desc').map((row) => row.r)).toEqual([
            'South',
            'Central',
            null,
        ]);
    });
});
