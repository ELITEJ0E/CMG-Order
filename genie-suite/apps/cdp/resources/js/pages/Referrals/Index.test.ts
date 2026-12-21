import { router } from '@inertiajs/vue3';
import { shallowMount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import ListBar from '@/components/list/ListBar.vue';
import ListTabs from '@/components/list/ListTabs.vue';
import Index from '@/pages/Referrals/Index.vue';
import { setPage } from '@test/inertia';
import { PICKED_LAST_YEAR, pickedLastYear } from '@test/period';

describe('All Referrals over a period picked', () => {
    it('keeps the period, its comparison and Match By as a tab or a search visits the list again', () => {
        setPage({ url: '/referrals/all?period=2026-10-13..2026-10-23&compare=year&align=date' });
        const referrals = shallowMount(Index, {
            props: {
                tabs: [{ key: 'all', count: 0 }],
                list: { rows: [], page: { page: 1, lastPage: 1, from: 0, to: 0, total: 0 } },
                query: { tab: null, q: '', sort: 'firstOrderAmount', dir: 'desc', page: 1 },
                period: pickedLastYear(),
                firstOrderOn: '2024-01-01',
                asOf: '2026-11-02',
                any: true,
                rulesSaved: true,
            },
            global: { renderStubDefaultSlot: true },
        });

        referrals.findComponent(ListTabs).vm.$emit('update:modelValue', 'rewarded');
        referrals.findComponent(ListBar).vm.$emit('update:search', 'aina');

        expect(router.get).toHaveBeenNthCalledWith(1, '/referrals/all', { ...PICKED_LAST_YEAR, tab: 'rewarded' }, expect.anything());
        expect(router.get).toHaveBeenNthCalledWith(2, '/referrals/all', { ...PICKED_LAST_YEAR, q: 'aina' }, expect.anything());
    });
});
