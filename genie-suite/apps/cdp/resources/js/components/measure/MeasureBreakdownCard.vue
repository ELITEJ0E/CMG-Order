<script setup lang="ts" generic="Tab extends string">
import { changeCell, numberCell, printedCell, textCell, useExportSection } from '@genie/ui/lib/page-export';
import type { SheetCell } from '@genie/ui/lib/page-export';
import { IconChevronDown } from '@tabler/icons-vue';
import { computed, nextTick, onMounted, ref, useTemplateRef, watch } from 'vue';
import { changeOf } from '@/change';
import type { Better } from '@/change';
import RecordLink from '@/components/list/RecordLink.vue';
import ChangePill from '@/components/page/ChangePill.vue';
import Panel from '@/components/page/Panel.vue';
import SegmentedSwitch from '@/components/page/SegmentedSwitch.vue';
import { __, formatNumber, formatShare } from '@/i18n';
import { openRecord } from '@/records';

/** A part of the figure: a Voucher, an order channel, an outlet. */
export type BreakdownRow = {
    key: string;
    name: string;
    /** Where the row opens; none for a row that opens nothing. */
    href?: string | null;
    /** What the row opens when it is not a page (a drawer: Points Used's Cash Uses); its name is then a button. */
    action?: (() => void) | null;
    /** The part's figure in the chosen dates; null for a rate of nothing. */
    value: number | null;
    /** In the period before; null with no comparison, or a rate of nothing then. */
    previous: number | null;
    /** A rate's weight, what it is over (Voucher ROI's Discount Given). */
    weight?: number;
    /** A bridge's row (`move`): a gain +1, a loss -1, a stock 0, printed with its sign. */
    sign?: -1 | 0 | 1;
    /** A bridge's Rate: "12.5% of quiet members". */
    note?: string;
    /** Which way is good for this row, when not the figure's (fewer going quiet). */
    better?: Better;
};

/** A tab: a set with its own order (`fixed`: tiers, stages) does not sort; a bridge (`move`) reads its rows in order. */
export type BreakdownTab<Tab extends string> = { value: Tab; label: string; fixed?: boolean; move?: boolean };

/**
 * A measure page's breakdown (the design system's: the Dashboard's `components/measure/MeasureBreakdownPanel.vue`, on
 * the CDP's table; CDP hi-fi v1.0 `shell.js` `convTrend`, v1.2's V7, V8, V14, V15): "<Figure> Breakdown", a tab per
 * part (plural nouns), and no Total row, the total being the figure above.
 *
 * - A figure that adds up (`k1`): the part's name on a soft bar of its size, its figure, its share of the total and
 *   its change.
 * - A rate (`k2`, with `weight`): the name, what the rate is over, This Period, Previous Period and the change.
 *
 * - A bridge (`move`, Active Members' Movement): each row's Rate, then This Period and Previous Period with their signs,
 *   and the change read in the row's own direction.
 *
 * The largest first; each figure column sorts, each tab keeping its own order, but a fixed set or a bridge keeps its
 * own. An open set (outlets, Vouchers) shows six rows, then Show All. In the page's Excel export it gives every row of
 * the tab shown, in its order, those past Show All too.
 */
const props = withDefaults(
    defineProps<{
        /** The figure's name: the title's, and a `k1` figure column's. */
        measure: string;
        /** A `k1` figure column's own header, where the prototype names it apart (`bd.measure`): "Points Held". */
        valueLabel?: string | null;
        tabs: BreakdownTab<Tab>[];
        /** The name column's header: "Voucher". */
        column: string;
        /** What the rows are, for Show All and the empty line: "Vouchers". */
        noun: string;
        rows: BreakdownRow[];
        format: (value: number) => string;
        better?: Better;
        /** A rate's change is in points. */
        rate?: boolean;
        /** For a rate (`k2`): what it is over, and its format. */
        weight?: { label: string; format: (value: number) => string } | null;
        /** Whether there is a period before to compare with. */
        compared: boolean;
        /** Six rows, then Show All. */
        open?: boolean;
        /**
         * The share column's own label and what it is of, for parts that overlap (a Member on two broadcast channels):
         * "Share of Reachable", over the figure. Without it, "Share", over the rows' sum.
         */
        share?: { label: string; of: number } | null;
        /** The comparison's column: the period's (`comparisonColumnName`); "Previous Period" without one. */
        previousColumn?: string;
    }>(),
    { better: 'higher', valueLabel: null, rate: false, weight: null, open: false, share: null, previousColumn: undefined },
);

const tab = defineModel<Tab>('tab', { required: true });

const SHOWN = 6;

type Column = 'value' | 'share' | 'weight' | 'note' | 'previous' | 'change';
type Sort = { by: Column; descending: boolean };

const current = computed(() => props.tabs.find((option) => option.value === tab.value));
const move = computed(() => current.value?.move === true);
/** Neither a fixed set nor a bridge sorts. */
const sortable = computed(() => !move.value && current.value?.fixed !== true);

const total = computed(() => props.share?.of ?? props.rows.reduce((sum, row) => sum + (row.value ?? 0), 0));
const top = computed(() => Math.max(0, ...props.rows.map((row) => row.value ?? 0)) || 1);

function changeValue(row: BreakdownRow): number | null {
    if (row.value === null || row.previous === null || (!props.rate && row.previous === 0)) {
        return null;
    }

    return props.rate ? row.value - row.previous : (row.value - row.previous) / Math.abs(row.previous);
}

const columns = computed(() => {
    const change = props.compared ? [{ key: 'change' as const, label: __('Change') }] : [];
    const periods = [{ key: 'value' as const, label: __('This Period') }, ...(props.compared ? [{ key: 'previous' as const, label: props.previousColumn ?? __('Previous Period') }] : [])];

    if (move.value) {
        return [{ key: 'note' as const, label: __('Rate') }, ...periods, ...change];
    }

    if (props.weight) {
        return [{ key: 'weight' as const, label: props.weight.label }, ...periods, ...change];
    }

    return [{ key: 'value' as const, label: props.valueLabel ?? props.measure }, { key: 'share' as const, label: props.share?.label ?? __('Share') }, ...change];
});

/**
 * Each figure column's width by its role, the same on every tab and page (the prototype's column rule): a count or
 * money 132, a share 96, This Period and Previous Period 120, a change 104, a bridge's Rate 200 (and the weight in its
 * place on the other tabs, so a tab switch moves no column). A column is never narrower than its header needs,
 * measured once drawn, so a longer label (another language) still fits.
 */
const ROLE_WIDTH: Record<Column, number> = { value: 132, weight: 132, share: 96, note: 200, previous: 120, change: 104 };
const bridged = computed(() => props.tabs.some((option) => option.move));

const head = useTemplateRef<HTMLTableRowElement>('head');
const needs = ref<Partial<Record<Column, number>>>({});

async function measureHeads(): Promise<void> {
    await nextTick();
    needs.value = Object.fromEntries(
        [...(head.value?.querySelectorAll<HTMLElement>('th[data-col]') ?? [])].map((th) => {
            const style = getComputedStyle(th);

            return [th.dataset.col, Math.ceil((th.firstElementChild as HTMLElement | null)?.scrollWidth ?? 0) + parseFloat(style.paddingLeft) + parseFloat(style.paddingRight)];
        }),
    );
}

onMounted(measureHeads);
watch(() => columns.value.map((col) => col.label).join('|'), measureHeads);

function widthOf(by: Column): number {
    // A rate's or a bridge's This Period is a period's column, as its Previous Period.
    const role = by === 'value' && (props.weight || move.value) ? ROLE_WIDTH.previous : by === 'weight' && bridged.value ? ROLE_WIDTH.note : ROLE_WIDTH[by];

    return Math.max(role, needs.value[by] ?? 0);
}

/** The name keeps 220px at least; below that the table scrolls sideways. */
const minWidth = computed(() => 220 + columns.value.reduce((sum, col) => sum + widthOf(col.key), 0));

/** Each tab's order, kept while the page is open (`sortAt`). */
const sorts = ref<Partial<Record<Tab, Sort>>>({});
const sort = computed<Sort>(() => sorts.value[tab.value] ?? { by: 'value', descending: true });

function flip(by: Column): void {
    sorts.value = { ...sorts.value, [tab.value]: { by, descending: sort.value.by === by ? !sort.value.descending : true } };
}

function sortValue(row: BreakdownRow, by: Column): number | null {
    return by === 'change' ? changeValue(row) : by === 'weight' ? (row.weight ?? null) : by === 'previous' ? row.previous : row.value;
}

const sorted = computed(() => {
    if (!sortable.value) {
        return props.rows;
    }

    const { by, descending } = sort.value;

    return [...props.rows].sort((a, b) => {
        const x = sortValue(a, by);
        const y = sortValue(b, by);

        // A row with nothing to sort by goes last either way; then by name.
        if (x === null || y === null) {
            return x === y ? a.name.localeCompare(b.name) : x === null ? 1 : -1;
        }

        return (descending ? y - x : x - y) || a.name.localeCompare(b.name);
    });
});

const showsAll = ref(false);
const collapsible = computed(() => props.open && sortable.value && props.rows.length > SHOWN);

function arrow(by: Column): string {
    return sort.value.by !== by ? '↕' : sort.value.descending ? '↓' : '↑';
}

function ariaSort(by: Column): 'ascending' | 'descending' | undefined {
    return sort.value.by !== by ? undefined : sort.value.descending ? 'descending' : 'ascending';
}

function cell(row: BreakdownRow, by: Column): string {
    if (by === 'share') {
        return total.value === 0 || row.value === null ? '' : formatShare(row.value / total.value);
    }

    if (by === 'note') {
        return row.note ?? '';
    }

    if (by === 'weight') {
        return row.weight === undefined ? '' : (props.weight?.format(row.weight) ?? formatNumber(row.weight));
    }

    const value = by === 'previous' ? row.previous : row.value;

    if (value === null) {
        return '';
    }

    // A bridge's gain and loss carry their sign.
    return `${row.sign === 1 ? '+' : row.sign === -1 ? '\u2212' : ''}${props.format(value)}`;
}

/** Each row's change pill, by its key. */
const changes = computed(() => new Map(props.rows.map((row) => [row.key, changeOf(row.value, row.previous, { better: row.better ?? props.better, rate: props.rate })])));

function exportCell(row: BreakdownRow, by: Column): SheetCell {
    if (by === 'change') {
        const change = changes.value.get(row.key);

        return change ? changeCell({ value: change.text, direction: change.direction }) : textCell(null);
    }

    if (by === 'note') {
        return textCell(row.note ?? null);
    }

    if (by === 'share' || by === 'weight') {
        return printedCell(cell(row, by));
    }

    const value = by === 'previous' ? row.previous : row.value;

    return value === null ? textCell(null) : numberCell(row.sign === -1 ? -value : value, cell(row, by));
}

useExportSection(() =>
    props.rows.length === 0
        ? null
        : {
              columns: [props.column, ...columns.value.map((col) => col.label)],
              rows: sorted.value.map((row) => [textCell(row.name), ...columns.value.map((col) => exportCell(row, col.key))]),
          },
);

function openRow(row: BreakdownRow, event: MouseEvent): void {
    if ((!row.href && !row.action) || (event.target as HTMLElement).closest('a, button') || window.getSelection()?.toString()) {
        return;
    }

    if (row.action) {
        row.action();

        return;
    }

    if (!row.href) {
        return;
    }

    openRecord(row.href, { title: row.name, opener: (event.currentTarget as HTMLElement).querySelector<HTMLElement>('a[href]') });
}
</script>

<template>
    <Panel :title="__(':measure Breakdown', { measure })" data-test="measure-breakdown">
        <template v-if="tabs.length > 1" #actions>
            <SegmentedSwitch v-model="tab" :options="tabs" :aria-label="__('Break down by')" />
        </template>

        <p v-if="rows.length === 0" class="data-tbl-empty" data-test="breakdown-empty">
            {{ __('No :things in the chosen dates.', { things: noun.toLocaleLowerCase() }) }}
        </p>
        <template v-else>
            <div class="data-tbl-wrap measure-bd" :class="{ 'is-open': showsAll || !collapsible }">
                <table class="data-tbl" :style="{ minWidth: `${minWidth}px` }">
                    <colgroup>
                        <col />
                        <col v-for="col in columns" :key="col.key" :style="{ width: `${widthOf(col.key)}px` }" />
                    </colgroup>
                    <thead>
                        <tr ref="head">
                            <th scope="col">{{ column }}</th>
                            <th v-for="col in columns" :key="col.key" scope="col" class="r" :data-col="col.key" :aria-sort="sortable && col.key !== 'note' ? ariaSort(col.key) : undefined">
                                <button
                                    v-if="sortable && col.key !== 'note'"
                                    type="button"
                                    class="data-tbl-sort"
                                    :class="{ 'is-sorted': sort.by === col.key }"
                                    :data-test="`sort-${col.key}`"
                                    @click="flip(col.key)"
                                >
                                    {{ col.label }}
                                    <span class="data-tbl-arrow" aria-hidden="true">{{ arrow(col.key) }}</span>
                                </button>
                                <span v-else>{{ col.label }}</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="(row, index) in sorted"
                            :key="row.key"
                            :class="{ 'data-tbl-opens': row.href || row.action, 'data-tbl-more': collapsible && index >= SHOWN }"
                            :data-test="`breakdown-${row.key}`"
                            @click="openRow(row, $event)"
                        >
                            <td>
                                <span v-if="!weight && !move" class="data-tbl-bln">
                                    <span class="data-tbl-bar" :style="{ width: `${Math.max(2, ((row.value ?? 0) / top) * 100)}%` }" aria-hidden="true" />
                                    <span class="data-tbl-nm">
                                        <button v-if="row.action" type="button" class="data-tbl-act" @click="row.action()">{{ row.name }}</button>
                                        <RecordLink v-else-if="row.href" :href="row.href" :name="row.name">{{ row.name }}</RecordLink>
                                        <template v-else>{{ row.name }}</template>
                                    </span>
                                </span>
                                <template v-else>
                                    <button v-if="row.action" type="button" class="data-tbl-act" @click="row.action()">{{ row.name }}</button>
                                    <RecordLink v-else-if="row.href" :href="row.href" :name="row.name">{{ row.name }}</RecordLink>
                                    <template v-else>{{ row.name }}</template>
                                </template>
                            </td>
                            <td v-for="col in columns" :key="col.key" class="r">
                                <template v-if="col.key === 'change'">
                                    <ChangePill v-if="changes.get(row.key)" :change="changes.get(row.key)!" />
                                </template>
                                <template v-else>{{ cell(row, col.key) }}</template>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <button v-if="collapsible" type="button" class="data-tbl-showall" :aria-expanded="showsAll" data-test="breakdown-show-all" @click="showsAll = !showsAll">
                {{ showsAll ? __('Show Fewer') : __('Show All :count :things', { count: formatNumber(rows.length), things: noun }) }}
                <IconChevronDown aria-hidden="true" />
            </button>
        </template>
    </Panel>
</template>
