import { flushPromises, mount } from '@vue/test-utils';
import type { VueWrapper } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import RecencyBandDrawer from '@/components/analytics/RecencyBandDrawer.vue';
import type { AnalyticsPeriod, RecencyBandData } from '@/types/cdp';
import { periodOf } from '@test/period';

/** Three days, 31 Oct to 2 Nov, the day before them 30 Oct. */
const period = periodOf({
    days: 3,
    start: '2026-10-31',
    end: '2026-11-02',
    dayBefore: '2026-10-30',
    query: { period: '3' },
    interval: 'day',
    points: [
        { start: '2026-10-31', end: '2026-10-31' },
        { start: '2026-11-01', end: '2026-11-01' },
        { start: '2026-11-02', end: '2026-11-02' },
    ],
});

function band(over: Partial<RecencyBandData> = {}): RecencyBandData {
    return {
        period: { start: '2026-10-31', end: '2026-11-02', dayBefore: '2026-10-30' },
        stage: 'lapsing',
        members: 400,
        // Of the four bands' 2,000 on the last day.
        share: 0.2,
        days: { median: 65, low: 30, high: 123 },
        trend: { band: [380, 390, 400], all: [1900, 1950, 2000] },
        cameFrom: [
            { stage: 'active', members: 300 },
            { stage: null, members: 60 },
            { stage: 'lapsing', members: 40 },
        ],
        wentTo: [
            { stage: 'dormant', members: 200 },
            { stage: 'lapsing', members: 40 },
        ],
        tiers: [
            { key: 'BRONZE', members: 300 },
            { key: 'DIAMOND', members: 100 },
        ],
        channels: [
            { key: 'mini_program', members: 200 },
            { key: null, members: 100 },
            { key: 'app', members: 50 },
            { key: 'pos', members: 50 },
        ],
        actions: { message: '/campaigns/create?segment=7', segment: { href: '/segments/7', existing: true }, members: '/members?filter%5Bstage%5D=lapsing' },
        ...over,
    };
}

const fetchMock = vi.fn();

function answer(data: RecencyBandData): void {
    fetchMock.mockResolvedValueOnce({ ok: true, json: async () => data });
}

let wrapper: VueWrapper | null = null;

async function openDrawer(over: { stage?: 'lapsing' | 'active'; period?: AnalyticsPeriod } = {}): Promise<VueWrapper> {
    wrapper = mount(RecencyBandDrawer, {
        props: { open: true, stage: over.stage ?? 'lapsing', period: over.period ?? period, tierNames: { BRONZE: 'Bronze' } },
        attachTo: document.body,
    });
    await flushPromises();

    return wrapper;
}

/** The drawer is in a portal on the body. */
const drawer = (): HTMLElement => document.querySelector<HTMLElement>('[data-test="band-drawer"]')!;
const part = (test: string): HTMLElement | null => drawer().querySelector<HTMLElement>(`[data-test="${test}"]`);
const rows = (test: string): string[][] =>
    [...(part(test)?.querySelectorAll('tbody tr') ?? [])].map((row) => [...row.querySelectorAll('td')].slice(1).map((cell) => cell.textContent!.trim()));
const head = (test: string): string[] => [...(part(test)?.querySelectorAll('thead th') ?? [])].map((cell) => cell.textContent!.trim());

describe("Recency's band drawer", () => {
    beforeEach(() => {
        fetchMock.mockReset();
        vi.stubGlobal('fetch', fetchMock);
    });

    afterEach(() => {
        wrapper?.unmount();
        wrapper = null;
        vi.unstubAllGlobals();
        document.body.innerHTML = '';
    });

    it("reads the band on the page's dates and shows its figures", async () => {
        answer(band());
        await openDrawer();

        expect(fetchMock).toHaveBeenCalledWith('/lifecycle/recency/bands/lapsing?period=3', expect.objectContaining({ headers: expect.objectContaining({ Accept: 'application/json' }) }));
        expect(drawer().textContent).toContain('Lapsing');
        expect(drawer().textContent).toContain('2× to 3× their usual gap');
        expect(part('band-members')!.textContent).toContain('400');
        expect(part('band-share')!.textContent).toContain('20.0%');
        expect(part('band-median')!.textContent).toContain('65');
        expect(part('band-spans')!.textContent).toContain('30–123d');
    });

    it('offers the ways out it is given, on the dates where they take them', async () => {
        answer(band());
        await openDrawer();

        expect(part('band-message')!.getAttribute('href')).toBe('/campaigns/create?segment=7');
        expect(part('band-segment')!.textContent!.trim()).toBe('Open Segment');
        expect(part('band-segment')!.getAttribute('href')).toBe('/segments/7?period=3');
        expect(part('band-view')!.textContent!.trim()).toBe('View These Members');
        expect(part('band-view')!.getAttribute('href')).toBe('/members?filter%5Bstage%5D=lapsing');
    });

    it('shows only View These Members to staff who cannot message or build', async () => {
        answer(band({ actions: { message: null, segment: null, members: '/members?filter%5Bstage%5D=lapsing' } }));
        await openDrawer();

        expect(part('band-message')).toBeNull();
        expect(part('band-segment')).toBeNull();
        expect([...drawer().querySelectorAll('[data-test="band-actions"] a')].map((link) => link.textContent!.trim())).toEqual(['View These Members']);
    });

    it('lists where they came from and went, by band on each day, with No order yet', async () => {
        answer(band());
        await openDrawer();

        expect(head('band-came-from')).toEqual(['No.', 'Band on 30 Oct', 'Members', 'Share']);
        expect(rows('band-came-from')).toEqual([
            ['Active', '300', '75.0%'],
            ['No order yet', '60', '15.0%'],
            ['Lapsing', '40', '10.0%'],
        ]);
        expect(head('band-went')).toEqual(['No.', 'Band on 2 Nov', 'Members', 'Share']);
        expect(rows('band-went')).toEqual([
            ['Dormant', '200', '83.3%'],
            ['Lapsing', '40', '16.7%'],
        ]);
    });

    it('names the tiers by the programme, a code it no longer has as itself, and the four order channels only', async () => {
        answer(band());
        await openDrawer();

        expect(rows('band-tiers')).toEqual([
            ['Bronze', '300', '75.0%'],
            ['DIAMOND', '100', '25.0%'],
        ]);
        // Members with no Visit in the year have no usual channel, and no row (v1.1 counts four channels).
        expect(rows('band-channels')).toEqual([
            ['Mini Program', '200', '66.7%'],
            ['Mobile App', '50', '16.7%'],
            ['POS', '50', '16.7%'],
        ]);
    });

    it('shows a dash for Share of Base and the days quiet when there are none', async () => {
        answer(band({ members: 0, share: null, days: null }));
        await openDrawer();

        expect(part('band-share')!.textContent).toContain('–');
        expect(part('band-median')!.textContent).toContain('–');
        expect(part('band-spans')!.textContent).toContain('–');
    });

    it('leaves out Came From and Went with no day before, and By Tier with no programme', async () => {
        answer(band({ period: { start: '2026-10-31', end: '2026-11-02', dayBefore: null }, cameFrom: null, wentTo: null, tiers: null }));
        await openDrawer();

        expect(part('band-came-from')).toBeNull();
        expect(part('band-went')).toBeNull();
        expect(part('band-tiers')).toBeNull();
        expect(part('band-channels')).not.toBeNull();
    });

    it('draws the band beside All Members in Count, and its share alone in Share', async () => {
        answer(band());
        await openDrawer();

        const legend = (): string[] => [...part('band-trend')!.querySelectorAll('.trend-legend > span')].map((key) => key.textContent!.trim());
        expect(part('band-trend')!.querySelector('h3')!.textContent).toBe('Lapsing Members Over Time');
        expect(legend()).toEqual(['Lapsing', 'All Members']);
        expect(part('band-trend')!.querySelectorAll('.trend-line')).toHaveLength(2);
        // Both modes keep 0 at the axis's foot (v1.1 `zero:true`).
        const axis = (): string[] => [...part('band-trend')!.querySelectorAll('.trend-ylab')].map((label) => label.textContent!.trim());
        expect(axis()).toContain('0');

        part('band-mode')!.querySelectorAll('button')[1].click();
        await flushPromises();

        expect(legend()).toEqual(['Lapsing (share of all members)']);
        expect(axis()).toContain('0%');
        expect(part('band-trend')!.querySelectorAll('.trend-line')).toHaveLength(1);
    });

    it('reads again when the dates change while it is open, and when another band is chosen', async () => {
        answer(band());
        const drawerWrapper = await openDrawer();

        answer(band({ members: 500 }));
        await drawerWrapper.setProps({ period: { ...period, query: { period: '7' } } });
        await flushPromises();

        expect(fetchMock).toHaveBeenLastCalledWith('/lifecycle/recency/bands/lapsing?period=7', expect.anything());
        expect(part('band-members')!.textContent).toContain('500');

        answer(band({ stage: 'active', members: 1500 }));
        await drawerWrapper.setProps({ stage: 'active' });
        await flushPromises();

        expect(fetchMock).toHaveBeenLastCalledWith('/lifecycle/recency/bands/active?period=7', expect.anything());
        expect(drawer().textContent).toContain('Up to 2× their usual gap');
        expect(part('band-members')!.textContent).toContain('1,500');
    });

    it('says when the figures could not be read, and reads them again on Try again', async () => {
        fetchMock.mockResolvedValueOnce({ ok: false, status: 503, json: async () => ({}) });
        await openDrawer();

        expect(drawer().textContent).toContain('The figures could not be read.');

        answer(band());
        part('band-retry')!.click();
        await flushPromises();

        expect(fetchMock).toHaveBeenCalledTimes(2);
        expect(part('band-members')!.textContent).toContain('400');
    });
});
