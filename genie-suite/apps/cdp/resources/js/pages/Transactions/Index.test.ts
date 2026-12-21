import { router } from '@inertiajs/vue3';
import { shallowMount } from '@vue/test-utils';
import type { VueWrapper } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import ListBar from '@/components/list/ListBar.vue';
import ListTable from '@/components/list/ListTable.vue';
import ListTabs from '@/components/list/ListTabs.vue';
import Index from '@/pages/Transactions/Index.vue';
import { ORDER_FILTERS } from '@/transactions';
import { setPage } from '@test/inertia';
import { paramsOf, PICKED_LAST_YEAR, pickedLastYear } from '@test/period';

/** All Orders over 13–23 Oct 2026 against the same days last year: its visits and its Export keep the whole period. */
function mountOrders(filter?: Record<string, string>): VueWrapper {
    setPage({ url: '/transactions?period=2026-10-13..2026-10-23&compare=year&align=date' });

    return shallowMount(Index, {
        props: {
            period: pickedLastYear(),
            firstOrderOn: '2024-01-01',
            asOf: '2026-11-02',
            tabs: { total: 0, all: 0, member: 0, walkIn: 0 },
            list: { rows: [], page: 1, lastPage: 1, from: 0, to: 0, total: 0 },
            choices: { outlet: [], channel: [], orderType: [], tier: [] },
            query: { sort: '-placed', per: 50, page: 1, ...(filter ? { filter } : {}) },
            defaultColumns: [],
            perPageOptions: [50],
            tiers: {},
            names: { outlets: {}, items: {}, categories: {} },
            can: { viewMembers: true },
        },
        global: { renderStubDefaultSlot: true },
    });
}

describe('All Orders over a period picked', () => {
    it('keeps the period, its comparison and Match By as a search or a tab visits the list again', () => {
        const orders = mountOrders();

        orders.findComponent(ListBar).vm.$emit('update:search', 'latte');
        orders.findComponent(ListTabs).vm.$emit('update:modelValue', 'member');

        expect(router.get).toHaveBeenCalledTimes(2);
        expect(router.get).toHaveBeenNthCalledWith(1, '/transactions', expect.objectContaining({ ...PICKED_LAST_YEAR, q: 'latte' }), expect.anything());
        expect(router.get).toHaveBeenNthCalledWith(2, '/transactions', expect.objectContaining({ ...PICKED_LAST_YEAR, filter: { member: 'member' } }), expect.anything());
    });

    it('exports the same period', () => {
        const href = mountOrders().find('[data-test="export"]').attributes('href');

        expect(href).toMatch(/^\/transactions\/export\?/);
        expect(paramsOf(href)).toMatchObject(PICKED_LAST_YEAR);
    });
});

describe("All Orders' column filters", () => {
    it('reads the URL filter of every column that filters, so its header shows it filtered', () => {
        // ListTable is generic over its rows: its props read as the page passes them.
        const table = mountOrders({ net: '1..1000' }).findComponent(ListTable).props() as unknown as { columns: { key: string; filter?: unknown }[]; filters: unknown };
        const filterable = table.columns.filter((column) => column.filter !== undefined).map((column) => column.key);

        // Customer filters through Member ID's filter.
        expect(filterable.filter((key) => key !== 'customer' && ORDER_FILTERS[key] === undefined)).toEqual([]);
        expect(table.filters).toEqual({ net: { from: '1', to: '1000' } });
    });
});
