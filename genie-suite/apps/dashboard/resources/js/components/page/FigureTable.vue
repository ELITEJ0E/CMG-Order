<script setup lang="ts" generic="T">
import type { SheetCell } from '@genie/ui/lib/page-export';
import { useExportSection } from '@genie/ui/lib/page-export';
import { changeCell, numberCell, textCell } from '@genie/ui/lib/page-export';
import { Link, router } from '@inertiajs/vue3';
import { IconChevronDown, IconChevronRight } from '@tabler/icons-vue';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    useTemplateRef,
    watch,
} from 'vue';
import DeltaCell from '@/components/dashboard/DeltaCell.vue';
import MiniSpark from '@/components/dashboard/MiniSpark.vue';
import type { ColumnFilterSpec } from '@/components/page/ColumnFilter.vue';
import FigureTableHead from '@/components/page/FigureTableHead.vue';
import type { FigureHeadCell } from '@/components/page/FigureTableHead.vue';
import { setHeightTileBody } from '@/components/page/tile-size';
import { PREVIEW_VISIT } from '@/composables/useDetailPreview';
import { pluralNoun, useEmptyLine } from '@/composables/useEmptyLine';
import { __ } from '@/i18n';
import type { ChangeStatus } from '@/lib/change-status';
import { nextSort, sortRows } from '@/lib/table-sort';
import type { SortDirection, SortValue, TableSort } from '@/lib/table-sort';
import type { DeltaCellValue } from '@/types/dashboard-viz';

export interface FigureColumn<Row> {
    key: string;
    label: string;
    /** The cell as text, right aligned: a formatted figure. */
    text?: (row: Row) => string;
    /** `start` sets a text column, such as a category, to the left. */
    align?: 'start';
    /** The cell as a change against the comparison period. */
    change?: (row: Row) => DeltaCellValue;
    /** The cell as a line through the period, such as a band's members. */
    spark?: (row: Row) => number[];
    /** The spark line's status, its row's change (flat, grey, when not given). */
    sparkStatus?: (row: Row) => ChangeStatus;
    /** A figure from the comparison period, such as Previous Period. */
    comparison?: boolean;
    /** A column whose source does not exist yet: every cell reads No data. */
    noData?: boolean;
    /**
     * The figure the column ranks by, or a text column's name (sorted A to
     * Z); a column without one does not sort.
     */
    value?: (row: Row) => SortValue;
    /**
     * A text column's values to filter the rows by (hi-fi v1.2 All Outlets'
     * Region): its header opens Sort A to Z or Z to A and the values. The
     * page filters its rows; the header shows and changes the filter.
     */
    filter?: ColumnFilterSpec;
    /** A class on the column's cells (not its header), such as one ink for every figure. */
    cellClass?: string;
}

/**
 * A cell of its own, such as a badge: the slot `cell-<key>` draws the
 * column's cells in place of its text; `name` draws a row's name, such as a
 * name with its definition (`TipLabel`), in a row without a link.
 */
export type FigureTableSlots<Row> = Record<
    `cell-${string}`,
    (props: { row: Row }) => unknown
> & { name?: (props: { row: Row }) => unknown };

/**
 * The one table format (hi-fi v0.1 spec, Tables, Sorting and Lists): a
 * record's name, then one column per figure. A row with a page opens it from
 * anywhere on the row, which lights up under the pointer (the prototype's
 * `tr[data-open-outlet]`); its name stays a link in plain ink, for the
 * keyboard, screen readers and opening in a new tab. A ranking table sorts
 * from its figure headers; a long one shows its first rows with Show All
 * under them, which opens it in the page (hi-fi v1.1: lists no longer
 * scroll in a box). Its header row stays pinned under the filter bar while
 * the page scrolls past it: a copy in a sticky strip over the table, its
 * cells set to the table's measured widths and scrolled sideways with it
 * (the prototype's `.bz-hstrip`), as a header inside the table cannot pin
 * past the box a wide table scrolls sideways in; while columns are hidden past
 * its right edge, the edge fades. In a card of a set size (a tile), the rows
 * that fit take the place of `limit`; with `limit` 0, in a card of the grid's
 * set heights only (band, panel, wide), so no row is ever cut off, and the
 * rows are never squeezed to fit. An empty table keeps its
 * header row over one centred line that names the period: "No outlets in
 * the last 28 days.".
 *
 * Given `children`, each row is a group with its rows nested under it (hi-fi
 * v1.2 All Items, By Category): a group row is set on the page's ground and
 * folds its rows away when selected; its figures are the whole group's.
 * Sorting orders the groups and the rows within each; `limit` counts groups,
 * but in a tile the lines that fit are counted, a group's and its rows'
 * alike, so a tile can stop inside a group.
 */
const props = withDefaults(
    defineProps<{
        rows: T[];
        rowKey: (row: T) => string;
        nameLabel: string;
        name: (row: T) => string;
        /** A plain line under the name, such as the outlet's region. */
        detail?: (row: T) => string | null;
        href?: (row: T) => string | undefined;
        /** Row links that open a slide-in over this page (`previewHref`). */
        opensPreview?: boolean | ((row: T) => boolean);
        columns: FigureColumn<T>[];
        /** The empty line in place of "No <rows> <period>.", for a list that says more. */
        emptyMessage?: string;
        /** The order the rows come in, marked on its header. */
        rankedBy?: TableSort;
        /** False for rows with an order of their own (tiers, stages). */
        sortable?: boolean;
        /** The row's size, drawn as a bar behind its name. */
        size?: (row: T) => number | null;
        /** Rows shown before Show All, or the rows that fit in a tile; 0 shows every row but in a set-height tile. */
        limit?: number;
        /** What the rows are, for Show All: "Outlets". */
        rowNoun?: string;
        /** A No. column first: each row's place in the order shown. */
        numbered?: boolean;
        /** Rows whose name is set bold, such as the band a page is about. */
        emphasis?: (row: T) => boolean;
        /** Each row's rows nested under it: the table lists groups. */
        children?: (row: T) => T[];
        /** A coloured dot before a row's name, such as its category's colour. */
        marker?: (row: T) => string | null;
        /** The pill after a group's name: "3 items". */
        groupBadge?: (row: T) => string;
    }>(),
    {
        detail: undefined,
        href: undefined,
        opensPreview: false,
        emptyMessage: undefined,
        rankedBy: undefined,
        sortable: true,
        limit: 6,
        rowNoun: undefined,
        numbered: false,
        emphasis: undefined,
        children: undefined,
        marker: undefined,
        groupBadge: undefined,
    },
);

/** The groups folded away, by row key. */
const collapsed = defineModel<string[]>('collapsed', { default: () => [] });
/** Show All's state, for a page that keeps it across several tables. */
const open = defineModel<boolean>('open', { default: false });

const slots = defineSlots<FigureTableSlots<T>>();

const sort = ref<TableSort | null>(props.rankedBy ?? null);

/**
 * A click anywhere on a row opens what its name links to. The name itself,
 * a control, or a click that ends a text selection is left alone.
 */
function openRow(event: MouseEvent, row: T) {
    const target = props.href?.(row);

    if (
        !target ||
        event.defaultPrevented ||
        (event.target as Element).closest('a, button') ||
        window.getSelection()?.toString()
    ) {
        return;
    }

    if (event.metaKey || event.ctrlKey) {
        window.open(target, '_blank', 'noopener');

        return;
    }

    router.visit(target, linkVisit(row));
}

const opensRows = computed(() => {
    const href = props.href;

    if (!href) {
        return false;
    }

    const children = props.children;

    return props.rows.some((row) =>
        children ? children(row).some((child) => !!href(child)) : !!href(row),
    );
});

function linkVisit(row: T) {
    const opens =
        typeof props.opensPreview === 'function'
            ? props.opensPreview(row)
            : props.opensPreview;

    return opens ? PREVIEW_VISIT : {};
}

watch(
    () => [props.rankedBy?.key, props.rankedBy?.direction],
    () => {
        sort.value = props.rankedBy ?? null;
    },
);

function sortsBy(column: FigureColumn<T>): boolean {
    return props.sortable && column.value !== undefined && !column.noData;
}

/** Rows in the order chosen: as they come while the table is in its own order. */
function sorted(rows: T[]): T[] {
    const current = sort.value;
    const ranked = props.rankedBy;

    if (
        current === null ||
        (current.key === ranked?.key && current.direction === ranked.direction)
    ) {
        return rows;
    }

    const column = props.columns.find((c) => c.key === current.key);

    return column?.value
        ? sortRows(rows, column.value, current.direction)
        : rows;
}

interface Entry {
    row: T;
    key: string;
    kind: 'row' | 'group' | 'child';
    /** The place of the row, or of the child's group, in the order shown. */
    index: number;
    /** A group's own key, which folds it. */
    group: string | null;
}

/** The rows drawn: every row, or each group with its rows unless folded. */
const entries = computed<Entry[]>(() =>
    sorted(props.rows).flatMap((row, index): Entry[] => {
        const key = props.rowKey(row);
        const children = props.children;

        if (!children) {
            return [{ row, key, kind: 'row', index, group: null }];
        }

        const group: Entry = {
            row,
            key: `group:${key}`,
            kind: 'group',
            index,
            group: key,
        };

        if (collapsed.value.includes(key)) {
            return [group];
        }

        return [
            group,
            ...sorted(children(row)).map(
                (child): Entry => ({
                    row: child,
                    key: `${key}:${props.rowKey(child)}`,
                    kind: 'child',
                    index,
                    group: null,
                }),
            ),
        ];
    }),
);

function fold(key: string) {
    collapsed.value = collapsed.value.includes(key)
        ? collapsed.value.filter((folded) => folded !== key)
        : [...collapsed.value, key];
}

function selectRow(event: MouseEvent, entry: Entry) {
    if (entry.group === null) {
        openRow(event, entry.row);
    } else if (!(event.target as Element).closest('button')) {
        fold(entry.group);
    }
}

function select(column: FigureColumn<T>) {
    sort.value = nextSort(sort.value, column.key, props.rankedBy ?? null);
}

function arrow(column: FigureColumn<T>): string {
    if (sort.value?.key !== column.key) {
        return '↕';
    }

    return sort.value.direction === 'desc' ? '↓' : '↑';
}

function ariaSort(column: FigureColumn<T>): FigureHeadCell['ariaSort'] {
    if (!sortsBy(column)) {
        return undefined;
    }

    if (sort.value?.key !== column.key) {
        return 'none';
    }

    return sort.value.direction === 'desc' ? 'descending' : 'ascending';
}

const largest = computed(() => {
    const size = props.size;

    if (!size) {
        return 0;
    }

    return Math.max(0, ...props.rows.map((row) => size(row) ?? 0));
});

/** The bar's width in percent of the name cell: 3% at least. */
function barWidth(row: T): string {
    const value = props.size?.(row) ?? 0;

    if (largest.value <= 0 || value <= 0) {
        return '0%';
    }

    return `${Math.max(3, (value / largest.value) * 100)}%`;
}

/**
 * The table in the Excel export (step 13, F9: a table exports as it is
 * shown): its columns, then every row in the order shown, past the rows
 * that fit and folded groups as they are. A figure stays a number printed
 * as the cell prints it; a spark line's column has no figure to give.
 */
useExportSection(() => {
    const columns = props.columns.filter(
        (column) =>
            column.noData ||
            column.text ||
            column.change ||
            (!column.spark && column.value),
    );
    const cell = (column: FigureColumn<T>, row: T): SheetCell => {
        if (column.noData) {
            return textCell(__('No data'));
        }

        if (column.change) {
            return changeCell(column.change(row));
        }

        const value = column.value?.(row);

        if (column.text) {
            return numberCell(
                typeof value === 'number' ? value : null,
                column.text(row),
            );
        }

        // A column drawn by its slot gives the figure it sorts by.
        return typeof value === 'number'
            ? numberCell(value, String(value))
            : textCell(value ?? null);
    };

    return {
        columns: [
            ...(props.numbered ? [__('No.')] : []),
            props.nameLabel,
            ...(props.detail ? [''] : []),
            ...columns.map((column) => column.label),
        ],
        rows: entries.value.map(({ row, kind, index }) => [
            ...(props.numbered
                ? [kind === 'child' ? textCell(null) : { value: index + 1 }]
                : []),
            {
                value: `${kind === 'child' ? '    ' : ''}${props.name(row)}`,
                bold: kind === 'group' || props.emphasis?.(row) === true,
            },
            ...(props.detail ? [textCell(props.detail(row))] : []),
            ...columns.map((column) => cell(column, row)),
        ]),
    };
});

const headCells = computed<FigureHeadCell[]>(() => [
    ...(props.numbered
        ? [
              {
                  key: '#no',
                  label: __('No.'),
                  class: 'data-tbl-no',
                  sortable: false,
                  sorted: false,
                  arrow: '',
              },
          ]
        : []),
    {
        key: '#name',
        label: props.nameLabel,
        sortable: false,
        sorted: false,
        arrow: '',
    },
    ...props.columns.map((column) => ({
        key: column.key,
        label: column.label,
        class: { r: column.align !== 'start' },
        sortable: sortsBy(column),
        sorted: sort.value?.key === column.key,
        arrow: arrow(column),
        ariaSort: ariaSort(column),
        filter: column.filter,
        direction: sort.value?.key === column.key ? sort.value.direction : null,
    })),
]);

/** A column menu's Sort A to Z or Z to A. */
function sortKey(key: string, direction: SortDirection) {
    sort.value = { key, direction };
}

function selectKey(key: string) {
    const column = props.columns.find((c) => c.key === key);

    if (column) {
        select(column);
    }
}

const card = useTemplateRef<HTMLElement>('card');
const wrap = useTemplateRef<HTMLElement>('wrap');
const table = useTemplateRef<HTMLTableElement>('table');
const showAll = useTemplateRef<HTMLElement>('showAll');

/**
 * The lines drawn that fit in the tile's body, when the table is in one
 * (hi-fi v1.1 My Dashboard): rows, or with groups, group and child lines.
 */
const fitted = ref<number | null>(null);
const collapsible = computed(() =>
    fitted.value !== null
        ? entries.value.length > fitted.value
        : props.limit > 0 && props.rows.length > props.limit,
);

/** Whether the line at `position`, of the row or group at `index`, waits for Show All. */
function isMore(position: number, index: number): boolean {
    if (!collapsible.value) {
        return false;
    }

    return fitted.value !== null
        ? position >= fitted.value
        : index >= props.limit;
}

/** The rows, or groups, shown at least in part before Show All. */
const shownRows = computed(() => {
    if (open.value || !collapsible.value) {
        return props.rows.length;
    }

    return fitted.value !== null
        ? (entries.value[fitted.value - 1]?.index ?? 0) + 1
        : props.limit;
});

defineExpose({ shownRows });

/** Show Fewer from far down the list: back to the list's top, under the filter bar. */
function toggleOpen() {
    open.value = !open.value;

    if (!open.value) {
        nextTick(() => {
            if (card.value && card.value.getBoundingClientRect().top < 0) {
                card.value.scrollIntoView({ block: 'start' });
            }
        });
    }
}

/** The table's header cells as laid out, for the pinned strip's. */
const widths = ref<number[]>([]);
const tableWidth = ref<number | null>(null);
/** Columns hidden past the right edge: the edge fades. */
const moreRight = ref(false);
/** How far the table is scrolled sideways, for the pinned strip's copy. */
const scrollX = ref(0);
let resizes: ResizeObserver | null = null;
let tileResizes: ResizeObserver | null = null;

function headerCells(): HTMLTableCellElement[] {
    return Array.from(table.value?.tHead?.rows[0]?.cells ?? []);
}

function measure() {
    widths.value = headerCells().map(
        (cell) => cell.getBoundingClientRect().width,
    );
    tableWidth.value = table.value?.getBoundingClientRect().width ?? null;
    followScroll();
}

/**
 * How many rows fit between the table's header and the foot of the tile's
 * body, leaving room for Show All when not every row fits. The table is the
 * body's last block, as in every tile that holds one.
 */
function fit() {
    const body = tileBody();
    const head = table.value?.tHead;
    const row = table.value?.tBodies[0]?.rows[0];

    if (!body || !head || !row || open.value) {
        return;
    }

    const rowHeight = row.getBoundingClientRect().height;

    if (rowHeight <= 0) {
        return;
    }

    const padding = parseFloat(getComputedStyle(body).paddingBottom);
    const room =
        body.getBoundingClientRect().bottom -
        padding -
        head.getBoundingClientRect().bottom;
    const all = Math.floor(room / rowHeight);

    if (all >= entries.value.length) {
        fitted.value = entries.value.length;

        return;
    }

    const button = showAll.value?.getBoundingClientRect().height ?? 40;

    // Show All may sit in the card's foot padding: a row with room of its own.
    fitted.value = Math.max(
        1,
        Math.floor(Math.min(room, room + padding - button) / rowHeight),
    );
}

function tileBody(): HTMLElement | null {
    return props.limit > 0
        ? (card.value?.closest<HTMLElement>('.tile [data-panel-body]') ?? null)
        : setHeightTileBody(card.value);
}

function observeTile() {
    const body = tileBody();

    tileResizes?.disconnect();

    if (!body || typeof ResizeObserver === 'undefined') {
        fitted.value = null;

        return;
    }

    tileResizes = new ResizeObserver(fit);
    tileResizes.observe(body);
}

function observeWidths() {
    if (typeof ResizeObserver === 'undefined' || !table.value) {
        return;
    }

    resizes?.disconnect();
    resizes = new ResizeObserver(measure);
    resizes.observe(table.value);
    headerCells().forEach((cell) => resizes!.observe(cell));
}

onMounted(() => {
    observeWidths();
    observeTile();
});
watch(
    () => [props.columns.map((column) => column.key).join(), props.numbered],
    () => nextTick(observeWidths),
);
watch(
    () => entries.value.length,
    () => nextTick(fit),
);
onBeforeUnmount(() => {
    resizes?.disconnect();
    tileResizes?.disconnect();
});

function followScroll() {
    const box = wrap.value;

    if (!box) {
        return;
    }

    scrollX.value = box.scrollLeft;
    moreRight.value = box.scrollLeft + box.clientWidth < box.scrollWidth - 1;
}

const emptyLine = useEmptyLine();

const emptyText = computed(() =>
    props.emptyMessage
        ? __(props.emptyMessage)
        : emptyLine(
              props.rowNoun
                  ? props.rowNoun.toLowerCase()
                  : pluralNoun(props.nameLabel),
          ),
);

const showAllLabel = computed(() =>
    props.rowNoun
        ? __('Show All :count :things', {
              count: String(props.rows.length),
              things: props.rowNoun,
          })
        : __('Show All :count', { count: String(props.rows.length) }),
);
</script>

<template>
    <div
        ref="card"
        class="data-tbl-card"
        :class="{
            'data-tbl-card--opens': opensRows,
            'data-tbl-card--more-right': moreRight,
            'data-tbl-card--open': open && collapsible,
        }"
        :data-shown-all="open && collapsible ? '' : undefined"
    >
        <div v-if="rows.length > 0" class="data-tbl-pin" aria-hidden="true">
            <table
                class="data-tbl"
                :class="{ 'data-tbl--dense': columns.length >= 5 }"
                :style="{
                    width: tableWidth === null ? undefined : `${tableWidth}px`,
                    transform: scrollX
                        ? `translateX(${-scrollX}px)`
                        : undefined,
                }"
            >
                <thead>
                    <FigureTableHead
                        :cells="headCells"
                        :widths="widths"
                        pinned
                        @select="selectKey"
                        @sort="sortKey"
                    />
                </thead>
            </table>
        </div>
        <div
            ref="wrap"
            class="data-tbl-wrap"
            :class="{ 'is-open': open }"
            @scroll="followScroll"
        >
            <table
                ref="table"
                class="data-tbl"
                :class="{ 'data-tbl--dense': columns.length >= 5 }"
            >
                <thead>
                    <FigureTableHead
                        :cells="headCells"
                        @select="selectKey"
                        @sort="sortKey"
                    />
                </thead>
                <tbody>
                    <tr
                        v-for="(
                            { row, key, kind, index, group }, position
                        ) in entries"
                        :key="key"
                        :class="{
                            'data-tbl-more': isMore(position, index),
                            'data-tbl-opens': kind !== 'group' && href?.(row),
                            'data-tbl-group': kind === 'group',
                            'data-tbl-child': kind === 'child',
                        }"
                        @click="
                            selectRow($event, { row, key, kind, index, group })
                        "
                    >
                        <td v-if="numbered" class="data-tbl-no">
                            {{ index + 1 }}
                        </td>
                        <td v-if="group !== null" class="data-tbl-name">
                            <span class="data-tbl-lead">
                                <button
                                    type="button"
                                    class="data-tbl-fold"
                                    :aria-expanded="!collapsed.includes(group)"
                                    :aria-label="
                                        collapsed.includes(group)
                                            ? __('Expand :name', {
                                                  name: name(row),
                                              })
                                            : __('Collapse :name', {
                                                  name: name(row),
                                              })
                                    "
                                    @click="fold(group)"
                                >
                                    <IconChevronRight
                                        stroke="2.5"
                                        aria-hidden="true"
                                    />
                                </button>
                                <i
                                    v-if="marker?.(row)"
                                    class="data-tbl-dot"
                                    :style="{ background: marker(row)! }"
                                    aria-hidden="true"
                                />
                                <span class="data-tbl-nm">{{ name(row) }}</span>
                                <span v-if="groupBadge" class="data-tbl-count">
                                    {{ groupBadge(row) }}
                                </span>
                            </span>
                        </td>
                        <td
                            v-else
                            class="data-tbl-name"
                            :class="{ 'is-emphasis': emphasis?.(row) }"
                        >
                            <span
                                v-if="kind === 'child' || marker"
                                class="data-tbl-lead"
                            >
                                <svg
                                    v-if="kind === 'child'"
                                    class="data-tbl-tree"
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="2"
                                    aria-hidden="true"
                                >
                                    <path d="M5 2v10a4 4 0 0 0 4 4h10" />
                                </svg>
                                <i
                                    v-if="marker?.(row)"
                                    class="data-tbl-dot"
                                    :style="{ background: marker(row)! }"
                                    aria-hidden="true"
                                />
                                <Link
                                    v-if="href?.(row)"
                                    :href="href(row)!"
                                    v-bind="linkVisit(row)"
                                    class="data-tbl-nm"
                                >
                                    {{ name(row) }}
                                </Link>
                                <span v-else class="data-tbl-nm">
                                    <slot name="name" :row="row">{{
                                        name(row)
                                    }}</slot>
                                </span>
                            </span>
                            <span v-else-if="size" class="data-tbl-bln">
                                <i
                                    class="data-tbl-bar"
                                    :style="{ width: barWidth(row) }"
                                    aria-hidden="true"
                                />
                                <Link
                                    v-if="href?.(row)"
                                    :href="href(row)!"
                                    v-bind="linkVisit(row)"
                                    class="data-tbl-nm"
                                >
                                    {{ name(row) }}
                                </Link>
                                <span v-else class="data-tbl-nm">
                                    <slot name="name" :row="row">{{
                                        name(row)
                                    }}</slot>
                                </span>
                            </span>
                            <template v-else>
                                <Link
                                    v-if="href?.(row)"
                                    :href="href(row)!"
                                    v-bind="linkVisit(row)"
                                >
                                    {{ name(row) }}
                                </Link>
                                <slot v-else name="name" :row="row">{{
                                    name(row)
                                }}</slot>
                            </template>
                            <span v-if="detail?.(row)" class="data-tbl-detail">
                                {{ detail(row) }}
                            </span>
                        </td>
                        <td
                            v-for="column in columns"
                            :key="column.key"
                            :class="[
                                column.cellClass,
                                {
                                    r: column.align !== 'start',
                                    'data-tbl-none': column.noData,
                                },
                            ]"
                        >
                            <template v-if="column.noData">{{
                                __('No data')
                            }}</template>
                            <DeltaCell
                                v-else-if="column.change"
                                v-bind="column.change(row)"
                            />
                            <slot
                                v-else-if="slots[`cell-${column.key}`]"
                                :name="`cell-${column.key}`"
                                :row="row"
                            />
                            <MiniSpark
                                v-else-if="column.spark"
                                class="data-tbl-spark"
                                :values="column.spark(row)"
                                :status="column.sparkStatus?.(row)"
                                :width="96"
                                :height="24"
                            />
                            <template v-else>{{ column.text?.(row) }}</template>
                        </td>
                    </tr>
                </tbody>
            </table>
            <p v-if="rows.length === 0" class="data-tbl-empty" role="status">
                {{ emptyText }}
            </p>
        </div>
        <button
            v-if="collapsible"
            ref="showAll"
            type="button"
            class="data-tbl-showall"
            :aria-expanded="open"
            @click="toggleOpen"
        >
            {{ open ? __('Show Fewer') : showAllLabel }}
            <IconChevronDown aria-hidden="true" />
        </button>
    </div>
</template>
