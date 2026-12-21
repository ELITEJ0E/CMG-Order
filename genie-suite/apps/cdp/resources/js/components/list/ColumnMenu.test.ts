import type { LedgerColumn, LedgerFilterValue } from '@genie/ui/components/ledger-table';
import { mount } from '@vue/test-utils';
import type { VueWrapper } from '@vue/test-utils';
import { afterEach, beforeAll, describe, expect, it } from 'vitest';
import ColumnMenu from '@/components/list/ColumnMenu.vue';

/**
 * A column menu's date filter (v1.1's table date filter is the kit's date field): From and To typed as DD/MM/YYYY or
 * picked from the calendar, the model `YYYY-MM-DD`, sent on Apply. The menu and the calendar are portaled to the body.
 */
beforeAll(() => {
    globalThis.ResizeObserver ??= class {
        observe(): void {}
        unobserve(): void {}
        disconnect(): void {}
    };
});

const dates: LedgerColumn<never> = { key: 'date', label: 'Date', width: 120, sortable: true, filter: { kind: 'dates' }, value: () => '' };
const range: LedgerColumn<never> = { key: 'items', label: 'Items', width: 90, align: 'end', sortable: true, filter: { kind: 'range' }, value: () => '' };

let wrapper: VueWrapper | null = null;

afterEach(() => {
    wrapper?.unmount();
    wrapper = null;
    document.body.innerHTML = '';
});

async function openMenu(column: LedgerColumn<never>, value?: LedgerFilterValue): Promise<VueWrapper> {
    wrapper = mount(ColumnMenu, { props: { column, value, sorted: null }, attachTo: document.body });
    await wrapper.find(`[data-test="column-${column.key}"]`).trigger('click');
    await new Promise((done) => setTimeout(done, 0));

    return wrapper;
}

const box = (name: 'from' | 'to'): HTMLInputElement => document.body.querySelector<HTMLInputElement>(`[data-test="filter-${name}"]`)!;
const apply = (): HTMLButtonElement => document.body.querySelector<HTMLButtonElement>('[data-test="filter-apply"]')!;

async function type(input: HTMLInputElement, text: string): Promise<void> {
    input.value = text;
    input.dispatchEvent(new Event('input', { bubbles: true }));
    await new Promise((done) => setTimeout(done, 0));
}

async function click(element: Element | null): Promise<void> {
    (element as HTMLElement).click();
    await new Promise((done) => setTimeout(done, 0));
}

const sent = (menu: VueWrapper): LedgerFilterValue | null | undefined => menu.emitted<[LedgerFilterValue | null]>('filter')?.at(-1)?.[0];

describe('a date filter in a column menu', () => {
    it('draws From and To as the date field, in the form kit’s DD/MM/YYYY', async () => {
        await openMenu(dates);

        expect(document.body.querySelectorAll('[data-slot="date-field"]')).toHaveLength(2);
        expect(box('from').placeholder).toBe('DD/MM/YYYY');
        expect(box('to').placeholder).toBe('DD/MM/YYYY');
        expect(document.body.querySelector('[aria-label="Choose a date for From"]')).not.toBeNull();
        expect(document.body.querySelector('[aria-label="Choose a date for To"]')).not.toBeNull();
        expect(document.body.querySelector('input[type="date"]')).toBeNull();
    });

    it('sends the typed days as YYYY-MM-DD on Apply, the one-digit form too', async () => {
        const menu = await openMenu(dates);

        await type(box('from'), '05/11/2026');
        await type(box('to'), '5.12.2026');
        await click(apply());

        expect(sent(menu)).toEqual({ from: '2026-11-05', to: '2026-12-05' });
    });

    it('sends a day picked from the calendar, and writes it in the box', async () => {
        const menu = await openMenu(dates);

        await type(box('from'), '05/11/2026');
        await click(document.body.querySelector('[aria-label="Choose a date for From"]'));
        expect(document.body.querySelector('[data-slot="calendar"]')).not.toBeNull();
        await click(document.body.querySelector('[data-day="2026-11-12"]'));

        expect(box('from').value).toBe('12/11/2026');
        // The calendar closed; the menu is still open, and the form still holds the draft.
        expect(document.body.querySelector('[data-slot="calendar"]')).toBeNull();
        expect(apply()).not.toBeNull();

        await click(apply());

        expect(sent(menu)).toEqual({ from: '2026-11-12' });
    });

    it('drops an end that is emptied, and leaves the model alone for a day that cannot be read', async () => {
        const menu = await openMenu(dates, { from: '2026-11-05', to: '2026-12-05' });

        expect(box('from').value).toBe('05/11/2026');
        expect(box('to').value).toBe('05/12/2026');

        await type(box('from'), '');
        await type(box('to'), '31/02/2026');
        await click(apply());

        expect(sent(menu)).toEqual({ to: '2026-12-05' });
    });

    it('applies on Enter in a box', async () => {
        const menu = await openMenu(dates);

        await type(box('to'), '01/01/2027');
        box('to').closest('form')!.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
        await new Promise((done) => setTimeout(done, 0));

        expect(sent(menu)).toEqual({ to: '2027-01-01' });
    });

    it('still draws a number range as number inputs', async () => {
        await openMenu(range);

        expect(document.body.querySelectorAll('.col-filter-range input[type="number"]')).toHaveLength(2);
        expect(document.body.querySelector('[data-slot="date-field"]')).toBeNull();
    });
});
