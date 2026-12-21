import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import RecencyBands from '@/components/analytics/RecencyBands.vue';
import type { LifecycleStageRow } from '@/types/cdp';
import { periodOf } from '@test/period';

const stages: LifecycleStageRow[] = (['active', 'lapsing', 'at_risk', 'dormant', 'never_visited'] as const).map((key, index) => ({
    key,
    members: 100 * (index + 1),
    share: null,
    previous: null,
    trend: [],
}));

const fetchMock = vi.fn();

describe("Member Trends' Recency bands", () => {
    beforeEach(() => {
        fetchMock.mockReset();
        // The drawer's reading is RecencyBandDrawer.test.ts's: here, only which band it asks for.
        fetchMock.mockReturnValue(new Promise(() => {}));
        vi.stubGlobal('fetch', fetchMock);
    });

    afterEach(() => {
        vi.unstubAllGlobals();
        document.body.innerHTML = '';
    });

    it("opens a band's drawer from its name, a button for the keyboard, and from anywhere on its row", async () => {
        const card = mount(RecencyBands, { props: { stages, period: periodOf({ query: { period: '7' } }), tierNames: {} }, attachTo: document.body });

        const name = card.get('[data-test="open-band-lapsing"]');
        expect(name.element.tagName).toBe('BUTTON');
        expect(name.attributes('aria-label')).toBe('Open Lapsing Members');

        await name.trigger('click');
        await flushPromises();

        expect(fetchMock).toHaveBeenCalledTimes(1);
        expect(fetchMock).toHaveBeenLastCalledWith('/lifecycle/recency/bands/lapsing?period=7', expect.anything());
        expect(document.querySelector('[data-test="band-drawer"]')).not.toBeNull();

        await card.get('[data-test="band-dormant"] td[data-test="members"]').trigger('click');
        await flushPromises();

        expect(fetchMock).toHaveBeenLastCalledWith('/lifecycle/recency/bands/dormant?period=7', expect.anything());

        card.unmount();
    });

    it('leaves out Never visited, which has no band', () => {
        const card = mount(RecencyBands, { props: { stages, period: periodOf(), tierNames: {} } });

        expect(card.findAll('tbody tr').map((row) => row.attributes('data-test'))).toEqual(['band-active', 'band-lapsing', 'band-at_risk', 'band-dormant']);
    });
});
