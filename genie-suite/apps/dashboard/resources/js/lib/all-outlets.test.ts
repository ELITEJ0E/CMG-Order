import { describe, expect, it, vi } from 'vitest';
import type {
    OutletOperationsRowData,
    OutletSalesRowData,
} from '@/types/generated/Outlets';
import {
    filterOutlets,
    outletRows,
    outletsCount,
    regionOptions,
} from './all-outlets';

// The translator reads the page's locale; English needs none.
vi.mock('@inertiajs/vue3', () => ({ usePage: () => ({ props: {} }) }));

function sales(over: Partial<OutletSalesRowData>): OutletSalesRowData {
    return {
        id: 'x',
        name: 'x',
        region: null,
        orders: 0,
        netSales: 0,
        grossProfit: null,
        grossMarginPct: null,
        changePct: null,
        ...over,
    };
}

function operations(
    over: Partial<OutletOperationsRowData>,
): OutletOperationsRowData {
    return {
        id: 'x',
        name: 'x',
        region: null,
        orders: 0,
        placedOrders: 0,
        prepTime: null,
        prepOrders: 0,
        serveTime: null,
        serveOrders: 0,
        deliveryTime: null,
        deliveryOrders: 0,
        fulfillmentRate: null,
        cancellationRate: null,
        refundRate: null,
        daysNotReported: 0,
        ...over,
    };
}

const rows = outletRows(
    [
        sales({ id: '1', name: 'Suria KLCC', region: 'Central', netSales: 10 }),
        sales({ id: '2', name: 'Gurney Plaza', region: 'North', netSales: 30 }),
    ],
    [
        operations({ id: '1', name: 'Suria KLCC', region: 'Central' }),
        operations({ id: '3', name: 'Komtar', region: null }),
    ],
);

describe('outletRows', () => {
    it('puts each outlet in one row, most net sales first', () => {
        expect(rows.map((row) => row.id)).toEqual(['2', '1', '3']);
        expect(rows[1].sales?.netSales).toBe(10);
        expect(rows[1].operations?.id).toBe('1');
        expect(rows[2]).toMatchObject({ sales: null, region: 'Unassigned' });
    });
});

describe('filterOutlets', () => {
    it('reads names and outlet ids', () => {
        expect(filterOutlets(rows, 'gurney', []).map((r) => r.id)).toEqual([
            '2',
        ]);
        expect(filterOutlets(rows, ' 3 ', []).map((r) => r.id)).toEqual(['3']);
    });

    it('keeps the regions chosen, every one when none is', () => {
        expect(filterOutlets(rows, '', ['Central', 'North'])).toHaveLength(2);
        expect(filterOutlets(rows, '', [])).toHaveLength(3);
    });
});

describe('regionOptions', () => {
    it('counts outlets by region, the most first', () => {
        const more = [...rows, { ...rows[0], id: '4' }];

        expect(regionOptions(more)).toEqual([
            { value: 'North', count: 2 },
            { value: 'Central', count: 1 },
            { value: 'Unassigned', count: 1 },
        ]);
    });
});

describe('outletsCount', () => {
    it('says how many are shown of how many', () => {
        expect(outletsCount(20, 76)).toBe('Showing 20 of 76 outlets');
        expect(outletsCount(7, 7)).toBe('Showing all 7 outlets');
        expect(outletsCount(0, 0)).toBe('No outlets');
        expect(outletsCount(1, 1)).toBe('Showing 1 outlet');
    });
});
