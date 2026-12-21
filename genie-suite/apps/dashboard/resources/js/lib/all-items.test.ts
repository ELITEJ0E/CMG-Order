import { describe, expect, it, vi } from 'vitest';
import type { MenuLedgerRowData } from '@/types/generated/Menu';
import { allItemsCount, allItemsList, matchesSearch } from './all-items';

// The translator reads the page's locale; English needs none.
vi.mock('@inertiajs/vue3', () => ({ usePage: () => ({ props: {} }) }));

function row(over: Partial<MenuLedgerRowData>): MenuLedgerRowData {
    return {
        key: 'x',
        name: 'x',
        category: null,
        subcategory: null,
        itemType: null,
        itemCount: null,
        units: 0,
        netSales: 0,
        grossProfit: 0,
        grossMarginPct: null,
        unitSharePct: 0,
        salesSharePct: 0,
        profitSharePct: 0,
        previousNetSales: null,
        previousGrossProfit: null,
        changePct: null,
        grossProfitChangePct: null,
        ...over,
    };
}

const latte = row({
    key: 'latte',
    name: 'Café Latte',
    category: 'Coffee',
    subcategory: 'Milk Coffee',
});
const mocha = row({
    key: 'mocha',
    name: 'Mocha',
    category: 'Coffee',
    subcategory: 'Milk Coffee',
});
const shake = row({
    key: 'shake',
    name: 'Chocolate Milkshake',
    category: 'Milkshake',
    subcategory: 'Shakes',
});
const ledger = {
    items: [latte, mocha, shake],
    categories: [
        row({ key: 'Coffee', name: 'Coffee', itemCount: 2 }),
        row({ key: 'Milkshake', name: 'Milkshake', itemCount: 1 }),
    ],
    subcategories: [
        row({
            key: '["Coffee","Milk Coffee"]',
            name: 'Milk Coffee',
            category: 'Coffee',
            subcategory: 'Milk Coffee',
            itemCount: 2,
        }),
        row({
            key: '["Milkshake","Shakes"]',
            name: 'Shakes',
            category: 'Milkshake',
            subcategory: 'Shakes',
            itemCount: 1,
        }),
    ],
};

describe('matchesSearch', () => {
    it('reads the item and its category, not its sub-category, whatever the case', () => {
        expect(matchesSearch(latte, 'LATTE')).toBe(true);
        expect(matchesSearch(latte, ' coffee ')).toBe(true);
        expect(matchesSearch(latte, 'milk coffee')).toBe(false);
        expect(matchesSearch(latte, '')).toBe(true);
    });
});

describe('allItemsList', () => {
    it('groups the matching items under their category', () => {
        const list = allItemsList('category', ledger, 'milk');

        expect(list.rows.map((r) => r.key)).toEqual(['Milkshake']);
        expect(list.children!.get('Milkshake')).toEqual([shake]);
        expect(list.itemCount).toBe(1);
    });

    it('groups items under their sub-category within its category', () => {
        const list = allItemsList('sub-category', ledger, '');

        expect(list.rows).toHaveLength(2);
        expect(list.children!.get('["Coffee","Milk Coffee"]')).toEqual([
            latte,
            mocha,
        ]);
    });

    it('lists the matching items By Item', () => {
        expect(allItemsList('item', ledger, 'mo')).toEqual({
            rows: [mocha],
            children: null,
            itemCount: 1,
        });
    });
});

describe('allItemsCount', () => {
    it('counts groups and items when every group shows', () => {
        expect(
            allItemsCount('category', allItemsList('category', ledger, ''), 20),
        ).toBe('Showing 2 categories, 3 items');
        expect(
            allItemsCount(
                'category',
                allItemsList('category', ledger, 'mocha'),
                20,
            ),
        ).toBe('Showing 1 category, 1 item');
    });

    it('counts what Show All holds back', () => {
        expect(
            allItemsCount(
                'sub-category',
                allItemsList('sub-category', ledger, ''),
                1,
            ),
        ).toBe('Showing 1 of 2 sub-categories');
        expect(allItemsCount('item', allItemsList('item', ledger, ''), 2)).toBe(
            'Showing 2 of 3 items',
        );
    });

    it('says all the items By Item', () => {
        expect(
            allItemsCount('item', allItemsList('item', ledger, ''), 20),
        ).toBe('Showing all 3 items');
        expect(
            allItemsCount(
                'category',
                allItemsList('category', ledger, 'zzz'),
                20,
            ),
        ).toBe('Showing 0 categories, 0 items');
    });
});
