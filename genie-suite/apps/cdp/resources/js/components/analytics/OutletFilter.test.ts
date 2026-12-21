import { mount } from '@vue/test-utils';
import type { VueWrapper } from '@vue/test-utils';
import { afterEach, beforeAll, describe, expect, it } from 'vitest';
import OutletFilter from '@/components/analytics/OutletFilter.vue';
import { router } from '@test/inertia';

/**
 * An analytics page's Outlets filter, its popover body now OutletChecklist's (voucher builder V5): every tick goes to
 * the URL's `outlets`, and all of them or none drops it. Its popover is portaled to the body.
 */
beforeAll(() => {
    globalThis.ResizeObserver ??= class {
        observe(): void {}
        unobserve(): void {}
        disconnect(): void {}
    };
});

let wrapper: VueWrapper | null = null;

afterEach(() => {
    wrapper?.unmount();
    wrapper = null;
    document.body.innerHTML = '';
});

const tick = (): Promise<void> => new Promise((done) => setTimeout(done, 0));
/** The URL the last tick visited. */
const visited = (): unknown => router.get.mock.lastCall?.[0];
const find = (test: string): HTMLElement | null => document.body.querySelector<HTMLElement>(`[data-test="${test}"]`);

async function click(test: string): Promise<void> {
    find(test)!.click();
    await tick();
}

async function openFilter(): Promise<void> {
    wrapper = mount(OutletFilter, {
        props: {
            choice: {
                options: [
                    { id: 'OUT-12', name: 'OUT-12' },
                    { id: 'OUT-7', name: 'OUT-7' },
                ],
                picked: null,
            },
        },
        attachTo: document.body,
    });
    document.body.querySelector<HTMLElement>('[data-test="outlets"] .filter-pill-trigger')!.click();
    await tick();
}

describe('the Outlets filter', () => {
    it('applies each tick to the URL, and Reset drops it', async () => {
        await openFilter();
        expect(find('outlets-count')?.textContent).toBe('2 of 2 selected');

        await click('outlet-OUT-7');
        expect(visited()).toBe('/?outlets=OUT-12');
        expect(find('outlets')?.textContent).toContain('Outlets (1)');
        expect(find('outlets-count')?.textContent).toBe('1 of 2 selected');

        await click('outlets-reset');
        expect(visited()).toBe('/');
        expect(find('outlets')?.textContent).toContain('Outlets: All');
    });

    it('reads none ticked as all outlets, and offers no outlet as typed', async () => {
        await openFilter();
        await click('outlets-clear');

        expect(visited()).toBe('/');
        expect(find('outlets-count')?.textContent).toBe('None ticked: all outlets');
        expect(find('outlets-all')?.getAttribute('aria-checked')).toBe('false');

        const search = document.body.querySelector<HTMLInputElement>('.filter-dim-q')!;
        search.value = 'OUT-NEW';
        search.dispatchEvent(new Event('input', { bubbles: true }));
        await tick();
        expect(find('outlet-new')).toBeNull();
    });

    it('starts each opening with an empty search: closing forgets what was typed (it is the checklist\'s own)', async () => {
        await openFilter();
        const search = (): HTMLInputElement => document.body.querySelector<HTMLInputElement>('.filter-dim-q')!;
        search().value = 'OUT-7';
        search().dispatchEvent(new Event('input', { bubbles: true }));
        await tick();
        expect(find('outlet-OUT-12')).toBeNull();

        document.body.querySelector<HTMLElement>('.outlet-pick-done')!.click();
        await tick();
        expect(find('outlets-pop')).toBeNull();

        document.body.querySelector<HTMLElement>('[data-test="outlets"] .filter-pill-trigger')!.click();
        await tick();
        expect(search().value).toBe('');
        expect(find('outlet-OUT-12')).not.toBeNull();
    });
});
