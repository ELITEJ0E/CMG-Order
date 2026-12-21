<script setup lang="ts" generic="Row">
import type { LedgerColumn, LedgerFilters, LedgerFilterValue, LedgerPage, LedgerSort } from '@genie/ui/components/ledger-table';
import { exportCardAttributes, printedCell, textCell, useExportPage, useExportSection } from '@genie/ui/lib/page-export';
import { router } from '@inertiajs/vue3';
import { IconChevronLeft, IconChevronRight } from '@tabler/icons-vue';
import { computed, inject, useTemplateRef } from 'vue';
import HoverTip from '@/components/page/HoverTip.vue';
import TipLabel from '@/components/page/TipLabel.vue';
import { __, formatDateTime, formatNumber } from '@/i18n';
import { pageTitleKey } from '@/pageExport';
import { openRecord, recordOf } from '@/records';
import ColumnMenu from './ColumnMenu.vue';

/**
 * A full-page list, read from the server a page at a time or shown whole (the design system's `.data-tbl`, at CDP hi-fi v1.0's list
 * density, `.data-tbl--list`). Each header is the column's menu (sort and filter), a sort button, or its label. The
 * list owns no data: the page reads its rows and turns sort, filters and page into its URL. A column's tip shows from
 * its header (v1.1 `th[data-tip]`).
 *
 * A list offers Export (prototype v1.1 `wireExport`, "this page only"): in the PDF as shown, and in Excel a sheet named
 * after the page (or the card around it) of the rows on this page, the columns shown, each as printed, a figure as a
 * number.
 */
const props = defineProps<{
    columns: LedgerColumn<Row>[];
    /** The keys shown, in the columns' order; a list always shows its first (`useShownColumns` keeps the rest). */
    visible: string[];
    rows: Row[];
    rowKey: (row: Row) => string | number;
    /** A row that opens a page, or a record's slide-in (records.ts). Its first cell's link is the keyboard's way in. */
    rowHref?: (row: Row) => string;
    /** The row's name, to head a record's slide-in while its page loads. */
    rowTitle?: (row: Row) => string;
    sort: LedgerSort;
    filters: LedgerFilters;
    /** Where the rows sit in the whole list; none for a list shown whole. */
    page?: LedgerPage;
    /**
     * A list whose rows are chosen rather than opened (the prototype's `sel-row`, the Change Log's): the chosen row's
     * key, and a click on a row chooses it. The page gives keyboards their own way to choose, a button in a cell.
     */
    selectedKey?: string | number | null;
}>();

const emit = defineEmits<{
    sort: [sort: LedgerSort];
    filter: [key: string, value: LedgerFilterValue | null];
    page: [page: number];
    select: [row: Row];
}>();

defineSlots<
    {
        empty?: () => unknown;
    } & Record<`cell-${string}`, (scope: { row: Row; value: string }) => unknown>
>();

const shown = computed(() => props.columns.filter((column) => props.visible.includes(column.key)));

/**
 * The narrowest a column without a width of its own gets. The table lays out fixed, so on a phone, where the sized
 * columns already fill the card, such a column would otherwise get nothing and vanish (All Referrals' Referrer and New
 * Member at 390). With this floor the table is never narrower than its columns and scrolls sideways instead, as the
 * prototype's does (`.tl-t` sizes each column to its words).
 */
const UNSIZED_COLUMN = 180;

const minWidth = computed(() => shown.value.reduce((sum, column) => sum + (column.width ?? column.minWidth ?? UNSIZED_COLUMN), 0));

function sortedBy(column: LedgerColumn<Row>): 'asc' | 'desc' | null {
    return props.sort.key === column.key ? (props.sort.descending ? 'desc' : 'asc') : null;
}

/** A sort-only header flips its column, or starts it the way the column reads first. */
function flip(column: LedgerColumn<Row>): void {
    const first = column.sortFirst ?? (column.align === 'end' ? 'desc' : 'asc');
    const descending = props.sort.key === column.key ? !props.sort.descending : first === 'desc';

    emit('sort', { key: column.key, descending });
}

function arrow(column: LedgerColumn<Row>): string {
    const sorted = sortedBy(column);

    return sorted === null ? '↕' : sorted === 'asc' ? '↑' : '↓';
}

const selectable = computed(() => props.selectedKey !== undefined);

function open(row: Row, event: MouseEvent): void {
    // A link, button or text being selected in the row keeps its own click.
    if ((event.target as HTMLElement).closest('a, button, input') || window.getSelection()?.toString()) {
        return;
    }

    if (!props.rowHref) {
        if (selectable.value) {
            emit('select', row);
        }

        return;
    }

    const href = props.rowHref(row);

    if (recordOf(href)) {
        openRecord(href, { title: props.rowTitle?.(row) ?? null, opener: (event.currentTarget as HTMLElement).querySelector<HTMLElement>('a[href]') });
    } else {
        router.visit(href);
    }
}

const pageTitle = inject(pageTitleKey, null);
const wrap = useTemplateRef<HTMLElement>('wrap');

useExportPage(() => [{ label: __('Exported'), value: formatDateTime(new Date().toISOString()) }]);
useExportSection(
    () =>
        props.rows.length === 0
            ? null
            : {
                  columns: shown.value.map((column) => column.label),
                  rows: props.rows.map((row) => shown.value.map((column) => column.exportCell?.(row) ?? (column.align === 'end' ? printedCell(column.value(row)) : textCell(column.value(row))))),
              },
    () => wrap.value,
);

const ariaSort = (column: LedgerColumn<Row>) => {
    const sorted = sortedBy(column);

    return sorted === null ? undefined : sorted === 'asc' ? 'ascending' : 'descending';
};
</script>

<template>
    <div ref="wrap" class="data-tbl-wrap" v-bind="exportCardAttributes(pageTitle)">
        <table class="data-tbl data-tbl--list" :style="{ minWidth: `${minWidth}px` }" data-test="list-table">
            <colgroup>
                <col v-for="column in shown" :key="column.key" :style="column.width ? { width: `${column.width}px` } : undefined" />
            </colgroup>
            <thead>
                <tr>
                    <th v-for="column in shown" :key="column.key" scope="col" :class="{ r: column.align === 'end' }" :aria-sort="ariaSort(column)">
                        <ColumnMenu
                            v-if="column.filter"
                            :column="column as LedgerColumn<never>"
                            :value="filters[column.key]"
                            :sorted="sortedBy(column)"
                            @sort="(direction) => emit('sort', { key: column.key, descending: direction === 'desc' })"
                            @filter="(value) => emit('filter', column.key, value)"
                        />
                        <HoverTip v-else-if="column.sortable" :tip="column.tip">
                            <button
                                type="button"
                                class="data-tbl-sort"
                                :class="{ 'is-sorted': sortedBy(column) !== null }"
                                :data-test="`sort-${column.key}`"
                                @click="flip(column)"
                            >
                                <span :class="{ 'data-tbl-tip': column.tip }">{{ column.label }}</span>
                                <span class="data-tbl-arrow" aria-hidden="true">{{ arrow(column) }}</span>
                            </button>
                        </HoverTip>
                        <TipLabel v-else-if="column.tip" :tip="column.tip">{{ column.label }}</TipLabel>
                        <template v-else>{{ column.label }}</template>
                    </th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="row in rows"
                    :key="rowKey(row)"
                    :class="{ 'data-tbl-opens': rowHref || selectable, 'is-selected': selectable && rowKey(row) === selectedKey }"
                    @click="open(row, $event)"
                >
                    <td v-for="column in shown" :key="column.key" :class="{ r: column.align === 'end' }">
                        <slot :name="`cell-${column.key}`" :row="row" :value="column.value(row)">{{ column.value(row) }}</slot>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>

    <div v-if="rows.length === 0" class="list-empty" data-test="list-empty">
        <slot name="empty" />
    </div>

    <div v-if="page && page.total > 0" class="list-pager" data-test="list-pager">
        <span data-test="list-range">{{ __(':from–:to of :total', { from: formatNumber(page.from), to: formatNumber(page.to), total: formatNumber(page.total) }) }}</span>
        <span class="list-pager-btns">
            <button type="button" :disabled="page.page <= 1" :aria-label="__('Previous page')" data-test="page-previous" @click="emit('page', page.page - 1)">
                <IconChevronLeft aria-hidden="true" />
            </button>
            <button type="button" :disabled="page.page >= page.lastPage" :aria-label="__('Next page')" data-test="page-next" @click="emit('page', page.page + 1)">
                <IconChevronRight aria-hidden="true" />
            </button>
        </span>
    </div>
</template>
