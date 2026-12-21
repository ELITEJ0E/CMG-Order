import { mount } from '@vue/test-utils';
import type { VueWrapper } from '@vue/test-utils';
import { afterEach, beforeAll, describe, expect, it } from 'vitest';
import Dropdown from '@/components/form/Dropdown.vue';
import type { DropdownOption } from '@/components/form/types';

/** The form kit Dropdown's search: its placeholder and name, a heading match, and "Use “…”" (`allowNew`). Its popover is portaled to the body. */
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
const search = (): HTMLInputElement => document.body.querySelector<HTMLInputElement>('.dd-search input')!;
const labels = (): (string | null)[] => [...document.body.querySelectorAll('.dd-opt-l')].map((label) => label.textContent);

async function type(text: string): Promise<void> {
    search().value = text;
    search().dispatchEvent(new Event('input', { bubbles: true }));
    await tick();
}

const options: DropdownOption<string>[] = [
    { value: 'BARLEY', label: 'BARLEY' },
    { value: 'ITM-9', label: 'Teh Tarik', group: 'Drinks' },
    { value: 'ITM-10', label: 'Kopi', group: 'Drinks' },
    { value: 'ITM-88', label: 'Nasi Lemak', group: 'Mains' },
];

async function open(props: Record<string, unknown> = {}): Promise<VueWrapper> {
    wrapper = mount(Dropdown<string>, {
        props: {
            options,
            modelValue: '',
            'onUpdate:modelValue': (next: string | string[]) => wrapper?.setProps({ modelValue: next }),
            ariaLabel: 'Item',
            searchable: true,
            testId: 'dd',
            ...props,
        },
        attachTo: document.body,
    });
    await wrapper.find('[data-test="dd"]').trigger('click');
    await tick();

    return wrapper;
}

describe('the Dropdown search', () => {
    it('offers no "Use" row unless allowNew', async () => {
        await open();
        await type('zzz');

        expect(find('dd-new')).toBeNull();
        expect(document.body.querySelector('.dd-empty')?.textContent).toBe('No match');
    });

    it('offers "Use “x”" with allowNew and chooses it as typed', async () => {
        const dd = await open({ allowNew: true });
        await type('ITM-LAUNCH');

        expect(find('dd-new')?.textContent).toContain('Use “ITM-LAUNCH”');
        find('dd-new')!.click();
        await tick();

        expect((dd.props() as { modelValue: string }).modelValue).toBe('ITM-LAUNCH');
        expect(find('dd')?.textContent).toContain('ITM-LAUNCH');
    });

    it('offers no "Use" row for text that is an option, whatever its case', async () => {
        await open({ allowNew: true });
        await type('barley');

        expect(find('dd-new')).toBeNull();
        expect(labels()).toEqual(['BARLEY']);

        await type('teh tarik');
        expect(find('dd-new')).toBeNull();
    });

    it('lists a group\'s options when the search matches its heading', async () => {
        await open();
        await type('drinks');

        expect(labels()).toEqual(['Teh Tarik', 'Kopi']);
    });

    it('shows the search placeholder and keeps the field\'s name in the search input\'s label', async () => {
        await open({ searchPlaceholder: 'Search items or categories' });

        expect(search().placeholder).toBe('Search items or categories');
        expect(search().getAttribute('aria-label')).toBe('Search Item');
    });

    it('says "Search" unless told', async () => {
        await open();

        expect(search().placeholder).toBe('Search');
    });
});
