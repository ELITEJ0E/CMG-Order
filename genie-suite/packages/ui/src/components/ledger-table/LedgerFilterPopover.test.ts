// @vitest-environment jsdom
import { mount } from '@vue/test-utils';
import type { VueWrapper } from '@vue/test-utils';
import { afterEach, beforeAll, describe, expect, it } from 'vitest';
import LedgerFilterPopover from './LedgerFilterPopover.vue';
import type { LedgerColumn, LedgerFilterValue, LedgerLabels } from './types';

/** The ledger table's column filter: a date column's From and To are the shared date field, a number range's are not. */
beforeAll(() => {
    globalThis.ResizeObserver ??= class {
        observe(): void {}
        unobserve(): void {}
        disconnect(): void {}
    };
});

const labels: LedgerLabels = {
    sortBy: (column) => `Sort by ${column}`,
    filterBy: (column) => `Filter by ${column}`,
    search: 'Search',
    selectAll: 'Select all',
    selected: (picked, of) => `${picked} of ${of}`,
    noMatches: 'No matches',
    contains: 'Contains',
    from: 'From',
    to: 'To',
    apply: 'Apply',
    cancel: 'Cancel',
    atLeast: (value) => `At least ${value}`,
    atMost: (value) => `At most ${value}`,
    between: (from, to) => `${from} to ${to}`,
    removeFilter: (chip) => `Remove ${chip}`,
    clearAll: 'Clear all',
    editColumns: 'Edit columns',
    resetColumns: 'Reset',
    noColumns: 'No columns',
    rowsPerPage: 'Rows per page',
    range: (from, to, total) => `${from}-${to} of ${total}`,
    page: (page, lastPage) => `Page ${page} of ${lastPage}`,
    previous: 'Previous',
    next: 'Next',
};

const dates: LedgerColumn<never> = { key: 'date', label: 'Date', filter: { kind: 'dates' }, value: () => '' };
const range: LedgerColumn<never> = { key: 'items', label: 'Items', filter: { kind: 'range' }, value: () => '' };

let wrapper: VueWrapper | null = null;

afterEach(() => {
    wrapper?.unmount();
    wrapper = null;
    document.body.innerHTML = '';
});

const tick = (): Promise<void> => new Promise((done) => setTimeout(done, 0));

async function openFilter(column: LedgerColumn<never>, extra: Partial<LedgerLabels> = {}): Promise<VueWrapper> {
    wrapper = mount(LedgerFilterPopover, { props: { column, value: undefined as LedgerFilterValue | undefined, labels: { ...labels, ...extra } }, attachTo: document.body });
    await wrapper.find(`[data-test="filter-${column.key}"]`).trigger('click');
    await tick();

    return wrapper;
}

const popover = (): HTMLElement => document.body.querySelector<HTMLElement>('[data-test="filter-popover-date"]')!;
const boxes = (): HTMLInputElement[] => [...popover().querySelectorAll<HTMLInputElement>('[data-slot="date-field"] input')];

/** The accessible name a label gives a control: its `<label for>` text. */
const nameOf = (input: HTMLInputElement): string => document.body.querySelector(`label[for="${input.id}"]`)?.textContent?.trim() ?? '';

describe('a date column’s filter', () => {
    it('is two date fields, From and To, each box named by its own label', async () => {
        await openFilter(dates);

        const [from, to] = boxes();

        expect(boxes()).toHaveLength(2);
        expect(popover().querySelector('input[type="date"]')).toBeNull();
        expect(from.placeholder).toBe('DD/MM/YYYY');
        expect(nameOf(from)).toBe('From');
        expect(nameOf(to)).toBe('To');
        // The calendar button sits outside the label: it does not add to the box's name.
        expect(popover().querySelectorAll('label button')).toHaveLength(0);
    });

    it('names each calendar button for its field', async () => {
        await openFilter(dates);

        const buttons = [...popover().querySelectorAll<HTMLButtonElement>('[data-slot="date-field-pick"]')];

        expect(buttons.map((button) => button.getAttribute('aria-label'))).toEqual(['Choose a date for From', 'Choose a date for To']);
    });

    it('lets the caller translate the button’s name, from the field’s own label', async () => {
        await openFilter(dates, { from: 'Dari', to: 'Hingga', chooseDateFor: (field) => `Pilih tarikh untuk ${field}` });

        const buttons = [...popover().querySelectorAll<HTMLButtonElement>('[data-slot="date-field-pick"]')];

        expect(buttons.map((button) => button.getAttribute('aria-label'))).toEqual(['Pilih tarikh untuk Dari', 'Pilih tarikh untuk Hingga']);
        expect(boxes().map(nameOf)).toEqual(['Dari', 'Hingga']);
    });

    it('applies the typed days as YYYY-MM-DD', async () => {
        wrapper = await openFilter(dates);
        const [from, to] = boxes();

        for (const [input, text] of [[from, '05/11/2026'], [to, '5.12.2026']] as const) {
            input.value = text;
            input.dispatchEvent(new Event('input', { bubbles: true }));
        }

        await tick();
        popover().querySelector<HTMLButtonElement>('[data-test="filter-apply"]')!.click();
        await tick();

        expect(wrapper.emitted('apply')?.at(-1)).toEqual([{ from: '2026-11-05', to: '2026-12-05' }]);
    });
});

describe('a number range’s filter', () => {
    it('still draws number inputs, no date field', async () => {
        await openFilter(range);
        const form = document.body.querySelector('[data-test="filter-popover-items"]')!;

        expect(form.querySelectorAll('input[type="number"]')).toHaveLength(2);
        expect(form.querySelector('[data-slot="date-field"]')).toBeNull();
    });
});
