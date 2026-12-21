import { aboutLines } from '@genie/ui/lib/page-export';
import { router } from '@inertiajs/vue3';
import { mount } from '@vue/test-utils';
import type { VueWrapper } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { nextTick } from 'vue';
import PeriodPicker from '@/components/analytics/PeriodPicker.vue';
import type { AnalyticsPeriod } from '@/types/cdp';
import { setPage } from '@test/inertia';
import { periodOf } from '@test/period';

let picker: VueWrapper | null = null;

function mountPicker(period: AnalyticsPeriod, compare = true, firstOrderOn = '2024-01-01'): VueWrapper {
    picker = mount(PeriodPicker, { props: { period, firstOrderOn, asOf: '2026-11-02', compare }, attachTo: document.body });

    return picker;
}

/** The pills' names, in the bar's order. */
function pills(wrapper: VueWrapper): string[] {
    return wrapper.findAll('.filter-pill-label').map((label) => label.text());
}

/** A button in an open popover, which reka renders at the end of the body. */
function popoverButton(name: string): HTMLButtonElement {
    const button = [...document.body.querySelectorAll<HTMLButtonElement>('[role="dialog"] button')].find((candidate) => candidate.textContent?.trim() === name);

    if (!button) {
        throw new Error(`No "${name}" in the open popover`);
    }

    return button;
}

async function settle(): Promise<void> {
    await nextTick();
    await new Promise((resolve) => setTimeout(resolve, 0));
    await nextTick();
}

describe('the period bar', () => {
    beforeEach(() => {
        window.sessionStorage.clear();
        setPage({ url: '/lifecycle?outlets=3' });
    });

    afterEach(() => {
        picker?.unmount();
        picker = null;
        document.body.innerHTML = '';
    });

    it('names the period and its comparison, with no hover text', () => {
        const bar = mountPicker(periodOf());

        expect(pills(bar)).toEqual(['Last 28 Days', 'Previous Period']);
        expect(bar.findAll('.filter-pill-trigger').every((trigger) => trigger.attributes('title') === undefined)).toBe(true);
        expect(bar.text()).toContain('As of 2 Nov 2026');
    });

    it('names dates picked and a comparison by Previous Year or its dates', () => {
        expect(pills(mountPicker(periodOf({ days: 30, start: '2026-09-01', end: '2026-09-30', query: { period: '2026-09' }, compare: { mode: 'year', align: 'weekday', start: '2025-09-01', end: '2025-09-30' } })))).toEqual([
            'Sep 2026',
            'Previous Year',
        ]);
        picker?.unmount();
        expect(pills(mountPicker(periodOf({ compare: { mode: 'custom', align: 'weekday', start: '2026-09-01', end: '2026-09-14' }, query: { compare: '2026-09-01..2026-09-14' } })))[1]).toBe(
            '1–14 Sep 2026',
        );
    });

    it('has no Compare pill on a page that compares nothing', () => {
        expect(pills(mountPicker(periodOf(), false))).toEqual(['Last 28 Days']);
    });

    it('says where the first order cuts the period, which keeps its name', () => {
        const bar = mountPicker(periodOf({ start: '2026-10-20', cut: true, firstDay: '2026-10-20', previous: null }), true, '2026-10-20');

        expect(pills(bar)[0]).toBe('Last 28 Days');
        expect(bar.find('[data-test="period-cut"]').text()).toBe('From 20 Oct 2026, when the CDP recorded its first order');
    });

    it('keeps the period for the tab\'s next period page', async () => {
        const bar = mountPicker(periodOf({ days: 91, start: '2026-08-04', query: { period: '91', compare: 'year' } }));

        expect(JSON.parse(window.sessionStorage.getItem('cdp.period') ?? 'null')).toEqual({ period: '91', compare: 'year' });

        await bar.setProps({ period: periodOf() });
        expect(JSON.parse(window.sessionStorage.getItem('cdp.period') ?? 'null')).toEqual({});
    });

    it('says the period and its comparison in the export\'s About sheet', () => {
        mountPicker(periodOf({ compare: { mode: 'year', align: 'weekday', start: '2025-10-07', end: '2025-11-03' }, previous: { start: '2025-10-07', end: '2025-11-03' }, query: { compare: 'year' } }));

        expect(aboutLines().slice(0, 2)).toEqual([
            { label: 'Period', value: 'Last 28 Days (6 Oct – 2 Nov 2026)' },
            { label: 'Compared with', value: 'Previous Year (7 Oct – 3 Nov 2025)' },
        ]);
        picker?.unmount();

        // A range picked is named by its days, once; the export leaves out what nothing is compared with.
        mountPicker(periodOf({ days: 21, start: '2026-10-10', end: '2026-10-30', query: { period: '2026-10-10..2026-10-30' } }), false);
        expect(aboutLines()[0]).toEqual({ label: 'Period', value: '10–30 Oct 2026' });
        expect(aboutLines()[1].label).toBe('As of');
    });

    it('visits the page with a preset picked in the popover, and with Previous Year', async () => {
        const bar = mountPicker(periodOf());

        await bar.findAll('.filter-pill-trigger')[0].trigger('click');
        await settle();
        popoverButton('Last 91 Days').click();
        await settle();
        popoverButton('Apply').click();
        await settle();

        expect(router.get).toHaveBeenLastCalledWith('/lifecycle', { outlets: '3', period: '91' }, { preserveScroll: true, preserveState: true });

        await bar.findAll('.filter-pill-trigger')[1].trigger('click');
        await settle();
        popoverButton('Previous Year').click();
        await settle();

        expect(router.get).toHaveBeenLastCalledWith('/lifecycle', { outlets: '3', compare: 'year' }, { preserveScroll: true, preserveState: true });
    });
});
