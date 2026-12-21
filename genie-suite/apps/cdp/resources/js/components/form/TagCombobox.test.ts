import { mount } from '@vue/test-utils';
import type { VueWrapper } from '@vue/test-utils';
import { afterEach, beforeAll, describe, expect, it } from 'vitest';
import OutletPicker from '@/components/form/OutletPicker.vue';
import TagCombobox from '@/components/form/TagCombobox.vue';
import type { DropdownOption } from '@/components/form/types';

/**
 * The voucher builder's pickers (v1.1 `renderItemPicker`, `renderOutletPicker`): the items under their categories, and
 * the outlets with Select All and Reset; each offers "Use “…”" for an ID no order carries yet. Their popovers are
 * portaled to the body.
 */
beforeAll(() => {
    globalThis.ResizeObserver ??= class {
        observe(): void {}
        unobserve(): void {}
        disconnect(): void {}
    };
    Element.prototype.scrollIntoView ??= () => {};
});

let wrapper: VueWrapper | null = null;

afterEach(() => {
    wrapper?.unmount();
    wrapper = null;
    document.body.innerHTML = '';
});

const tick = (): Promise<void> => new Promise((done) => setTimeout(done, 0));
const find = (test: string): HTMLElement | null => document.body.querySelector<HTMLElement>(`[data-test="${test}"]`);

async function type(input: HTMLInputElement, text: string): Promise<void> {
    input.value = text;
    input.dispatchEvent(new Event('input', { bubbles: true }));
    await tick();
}

async function click(element: Element | null): Promise<void> {
    (element as HTMLElement).click();
    await tick();
}

const items: DropdownOption<string>[] = [
    { value: 'ITM-5', label: 'ITM-5' },
    { value: 'ITM-9', label: 'Teh Tarik', group: 'Drinks' },
    { value: 'ITM-88', label: 'Nasi Lemak', group: 'Mains' },
];

async function openItems(value: string[] = []): Promise<VueWrapper> {
    wrapper = mount(TagCombobox<string>, {
        props: {
            options: items,
            modelValue: value,
            'onUpdate:modelValue': (next: string[]) => wrapper?.setProps({ modelValue: next }),
            buttonLabel: 'Add Items',
            searchPlaceholder: 'Search items or categories',
            ariaLabel: 'Eligible Items',
            allowNew: true,
            testId: 'items',
        },
        attachTo: document.body,
    });
    await wrapper.find('[data-test="items"]').trigger('click');
    await tick();

    return wrapper;
}

const model = (picker: VueWrapper): string[] => (picker.props() as { modelValue: string[] }).modelValue;

describe('the item picker', () => {
    it('lists the items with no category first, then each category under its heading', async () => {
        await openItems();

        expect([...document.body.querySelectorAll('.dd-grp')].map((heading) => heading.textContent)).toEqual(['Drinks', 'Mains']);
        expect([...document.body.querySelectorAll('.dd-opt-l')].map((label) => label.textContent)).toEqual(['ITM-5', 'Teh Tarik', 'Nasi Lemak']);
    });

    it('searches items and categories, offering the search as typed after what it matches', async () => {
        await openItems();
        await type(document.body.querySelector<HTMLInputElement>('.dd-search input')!, 'drinks');

        expect([...document.body.querySelectorAll('.dd-opt-l')].map((label) => label.textContent)).toEqual(['Teh Tarik', 'Use “drinks”']);
    });

    it('offers "Use “…”" for an ID no item is, adds it as typed, and lists it ticked to untick', async () => {
        const picker = await openItems(['ITM-88']);
        await type(document.body.querySelector<HTMLInputElement>('.dd-search input')!, 'ITM-LAUNCH');

        expect(find('items-new')?.textContent).toContain('Use “ITM-LAUNCH”');
        await click(find('items-new'));

        expect(model(picker)).toEqual(['ITM-88', 'ITM-LAUNCH']);
        expect(find('items-ITM-LAUNCH')?.getAttribute('data-state')).toBe('checked');
        expect(find('items-tag-ITM-LAUNCH')?.textContent).toContain('ITM-LAUNCH');
        expect(document.body.querySelector('.cbox-foot')?.textContent).toContain('2 of 4 selected');

        // Typed again exactly, it is already there: nothing to add.
        await type(document.body.querySelector<HTMLInputElement>('.dd-search input')!, 'ITM-LAUNCH');
        expect(find('items-new')).toBeNull();
    });

    it('offers no "Use" row for an ID or name typed in another case', async () => {
        await openItems();
        await type(document.body.querySelector<HTMLInputElement>('.dd-search input')!, 'itm-5');
        expect(find('items-new')).toBeNull();

        await type(document.body.querySelector<HTMLInputElement>('.dd-search input')!, ' teh tarik ');
        expect(find('items-new')).toBeNull();
    });
});

async function openOutlets(value: string[] = []): Promise<VueWrapper> {
    wrapper = mount(OutletPicker, {
        props: {
            options: [
                { id: 'OUT-12', name: 'OUT-12' },
                { id: 'OUT-7', name: 'Bangsar' },
            ],
            modelValue: value,
            'onUpdate:modelValue': (next: string[]) => wrapper?.setProps({ modelValue: next }),
        },
        attachTo: document.body,
    });

    return wrapper;
}

const trigger = (): string => find('outlet-picker')?.textContent?.trim() ?? '';

describe('the outlet picker', () => {
    it('reads what is picked as v1.1 does', async () => {
        const picker = await openOutlets();
        expect(trigger()).toBe('No outlets selected');

        await picker.setProps({ modelValue: ['OUT-7'] });
        expect(trigger()).toBe('1 of 2 outlets selected');

        await picker.setProps({ modelValue: ['OUT-12', 'OUT-7'] });
        expect(trigger()).toBe('All outlets (2)');
    });

    it('ticks outlets and Select All, and Reset clears to none', async () => {
        const picker = await openOutlets();
        await click(find('outlet-picker'));

        await click(find('outlet-picker-outlet-OUT-7'));
        expect(model(picker)).toEqual(['OUT-7']);
        expect(find('outlet-picker-count')?.textContent).toBe('1 of 2 selected');

        await click(find('outlet-picker-all'));
        expect(model(picker)).toEqual(['OUT-12', 'OUT-7']);

        await click(find('outlet-picker-reset'));
        expect(model(picker)).toEqual([]);
    });

    it('offers "Use “…”" for an outlet no order carries yet, and counts it', async () => {
        const picker = await openOutlets(['OUT-7']);
        await click(find('outlet-picker'));
        await type(document.body.querySelector<HTMLInputElement>('.filter-dim-q')!, 'OUT-NEW');

        expect(find('outlet-picker-outlet-new')?.textContent).toContain('Use “OUT-NEW”');
        await click(find('outlet-picker-outlet-new'));

        expect(model(picker)).toEqual(['OUT-7', 'OUT-NEW']);
        expect(find('outlet-picker-outlet-OUT-NEW')?.getAttribute('aria-checked')).toBe('true');
        expect(trigger()).toBe('2 of 3 outlets selected');

        // A name is matched too: Bangsar is OUT-7, nothing to add.
        await type(document.body.querySelector<HTMLInputElement>('.filter-dim-q')!, 'Bangsar');
        expect(find('outlet-picker-outlet-new')).toBeNull();
    });
});
