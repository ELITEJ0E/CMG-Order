<script setup lang="ts">
import { IconSearch, IconX } from '@tabler/icons-vue';
import { useResizeObserver } from '@vueuse/core';
import { computed, ref, useTemplateRef, watch } from 'vue';
import MenuGroupBadge from '@/components/menu/MenuGroupBadge.vue';
import EditColumns from '@/components/page/EditColumns.vue';
import type { EditableColumn } from '@/components/page/EditColumns.vue';
import FigureTable from '@/components/page/FigureTable.vue';
import type { FigureColumn } from '@/components/page/FigureTable.vue';
import SegmentedSwitch from '@/components/page/SegmentedSwitch.vue';
import { Panel } from '@/components/panel';
import { useDetailPreview } from '@/composables/useDetailPreview';
import { useRememberedState } from '@/composables/useRememberedState';
import { __ } from '@/i18n';
import { allItemsCount, allItemsList } from '@/lib/all-items';
import type { AllItemsView } from '@/lib/all-items';
import { categoryColours } from '@/lib/category-colour';
import { formatNumber, formatPercent } from '@/lib/format';
import { changePctCell, formatMetric } from '@/lib/metrics';
import type { MenuLedgerRowData, MenuQuadrant } from '@/types/generated/Menu';

type Row = MenuLedgerRowData;

/**
 * All Items' table (hi-fi v1.2): every item in one table, By Category and By
 * Sub-category with the items nested under their group, or By Item. The
 * search reads items' and categories' names. The view and the search are
 * models: the page keeps them in its address, a card keeps them to itself.
 *
 * The toolbar stays pinned under the filter bar on wider screens, with the
 * header row under it; once the card's own title row has scrolled away, a
 * copy of the view switch shows in the toolbar.
 */
const props = defineProps<{
    items: Row[];
    categories: Row[];
    subcategories: Row[];
    /** Each item's Menu Engineering group against the whole menu, by key. */
    groups: Partial<Record<string, MenuQuadrant>>;
}>();

const view = defineModel<AllItemsView>('view', { default: 'category' });
const search = defineModel<string>('search', { default: '' });

const LIMIT = 20;

const VIEWS: { value: AllItemsView; label: string }[] = [
    { value: 'category', label: __('By Category') },
    { value: 'sub-category', label: __('By Sub-category') },
    { value: 'item', label: __('By Item') },
];

const NAME_LABEL: Record<AllItemsView, string> = {
    category: __('Category and Item'),
    'sub-category': __('Sub-category and Item'),
    item: __('Item'),
};

const ROW_NOUN: Record<AllItemsView, string> = {
    category: __('Categories'),
    'sub-category': __('Sub-categories'),
    item: __('Items'),
};

/** A group row: a category or a sub-category, never an item. */
function isGroup(row: Row): boolean {
    return row.itemCount !== null;
}

/** Always shown: where the row sits in the menu. */
const PLACE_COLUMNS: FigureColumn<Row>[] = [
    {
        key: 'category',
        label: __('Category'),
        align: 'start',
        text: (row) => row.category ?? '',
    },
    {
        key: 'subcategory',
        label: __('Sub-category'),
        align: 'start',
        text: (row) => (isGroup(row) ? '' : (row.subcategory ?? '')),
    },
];

type EditableFigure = FigureColumn<Row> & {
    section: string;
    /** The column's name in Edit Columns, where its header is too short. */
    editLabel?: string;
};

const FIGURE_COLUMNS: EditableFigure[] = [
    {
        key: 'units',
        label: __('Units'),
        section: __('Sales'),
        text: (row) => formatNumber(row.units),
        value: (row) => row.units,
    },
    {
        key: 'netSales',
        label: __('Net Sales'),
        section: __('Sales'),
        text: (row) => formatMetric('netSales', row.netSales),
        value: (row) => row.netSales,
    },
    {
        key: 'salesShare',
        label: __('% of Sales'),
        section: __('Sales'),
        text: (row) => formatPercent(row.salesSharePct),
        value: (row) => row.salesSharePct,
    },
    {
        key: 'unitShare',
        label: __('Share'),
        editLabel: __('Share (Units)'),
        section: __('Sales'),
        text: (row) => formatPercent(row.unitSharePct),
        value: (row) => row.unitSharePct,
    },
    {
        key: 'change',
        label: __('Change'),
        section: __('Sales'),
        change: (row) => changePctCell(row.changePct),
        value: (row) => row.changePct,
    },
    {
        key: 'grossProfit',
        label: __('Gross Profit'),
        section: __('Profitability'),
        cellClass: 'data-tbl-gain',
        text: (row) => formatMetric('grossProfit', row.grossProfit),
        value: (row) => row.grossProfit,
    },
    {
        key: 'grossMargin',
        label: __('Gross Margin %'),
        section: __('Profitability'),
        text: (row) => formatPercent(row.grossMarginPct),
        value: (row) => row.grossMarginPct,
    },
    {
        key: 'profitShare',
        label: __('% of Profit'),
        section: __('Profitability'),
        text: (row) => formatPercent(row.profitSharePct),
        value: (row) => row.profitSharePct,
    },
    {
        key: 'group',
        label: __('Menu Engineering'),
        section: __('Classification'),
        align: 'start',
    },
    {
        key: 'itemType',
        label: __('Item Type'),
        section: __('Classification'),
        align: 'start',
        text: (row) => (isGroup(row) ? '' : (row.itemType ?? '—')),
    },
];

const EDITABLE: EditableColumn[] = FIGURE_COLUMNS.map((column) => ({
    key: column.key,
    label: column.editLabel ?? column.label,
    section: column.section,
}));

const DEFAULT_COLUMNS = FIGURE_COLUMNS.map((column) => column.key);

const state = useRememberedState(
    { open: false, columns: [...DEFAULT_COLUMNS] },
    'Menu/all-items',
);

const columns = computed(() => [
    ...PLACE_COLUMNS,
    ...FIGURE_COLUMNS.filter((column) => state.columns.includes(column.key)),
]);

const list = computed(() =>
    allItemsList(
        view.value,
        {
            items: props.items,
            categories: props.categories,
            subcategories: props.subcategories,
        },
        search.value,
    ),
);

/** The table, which knows how many rows it shows: fewer than LIMIT in a card. */
const table = useTemplateRef<{ shownRows: number }>('table');

const count = computed(() =>
    allItemsCount(
        view.value,
        list.value,
        table.value?.shownRows ?? (state.open ? list.value.rows.length : LIMIT),
    ),
);

/** Folded groups, by key; every group opens again in another view. */
const collapsed = ref<string[]>([]);

watch(view, () => (collapsed.value = []));

const grouped = computed(() => list.value.children !== null);
const anyFolded = computed(() => collapsed.value.length > 0);

function foldAll() {
    collapsed.value = anyFolded.value
        ? []
        : list.value.rows.map((row) => row.key);
}

function children(row: Row): Row[] {
    return list.value.children?.get(row.key) ?? [];
}

function badge(row: Row): string {
    const shown = children(row).length;

    return shown === 1
        ? __('1 item')
        : __(':count items', { count: formatNumber(shown) });
}

const { previewHref } = useDetailPreview();

function itemHref(row: Row): string | undefined {
    return isGroup(row)
        ? undefined
        : previewHref({ kind: 'item', key: row.key }, row.name);
}

const colours = computed(() =>
    categoryColours(props.categories.map((category) => category.name)),
);

/** The category's colour; a category's own row carries its name only. */
function marker(row: Row): string | null {
    return colours.value.get(row.category ?? row.name) ?? null;
}

/** The toolbar's height, for the header row pinned under it. */
const bar = useTemplateRef<HTMLElement>('bar');
const barHeight = ref(0);

useResizeObserver(bar, ([entry]) => {
    barHeight.value = entry.borderBoxSize?.[0]?.blockSize ?? 0;
});
</script>

<template>
    <Panel
        :title="__('Items')"
        panel-class="wt-card"
        :style="{ '--wt-bar-h': `${barHeight}px` }"
    >
        <template #actions>
            <p class="wt-count" role="status">{{ count }}</p>
            <SegmentedSwitch
                v-model="view"
                :options="VIEWS"
                :aria-label="__('Items')"
            />
        </template>

        <div ref="bar" class="wt-bar">
            <div class="wt-search">
                <IconSearch class="wt-search-icon" aria-hidden="true" />
                <input
                    v-model="search"
                    type="search"
                    class="wt-search-input"
                    :placeholder="__('Search Items')"
                    :aria-label="__('Search Items')"
                    maxlength="100"
                />
                <button
                    v-if="search"
                    type="button"
                    class="wt-search-clear"
                    :aria-label="__('Clear Search')"
                    @click="search = ''"
                >
                    <IconX aria-hidden="true" />
                </button>
            </div>
            <div class="wt-acts">
                <SegmentedSwitch
                    v-model="view"
                    class="wt-view-pin"
                    :options="VIEWS"
                    :aria-label="__('Items')"
                />
                <button
                    v-if="grouped"
                    type="button"
                    class="wt-btn"
                    @click="foldAll"
                >
                    {{ anyFolded ? __('Expand All') : __('Collapse All') }}
                </button>
                <EditColumns
                    v-model="state.columns"
                    :columns="EDITABLE"
                    :defaults="DEFAULT_COLUMNS"
                />
            </div>
        </div>

        <FigureTable
            ref="table"
            v-model:open="state.open"
            v-model:collapsed="collapsed"
            class="wt-table all-items"
            :rows="list.rows"
            :row-key="(row) => row.key"
            :name-label="NAME_LABEL[view]"
            :name="(row) => row.name"
            :href="itemHref"
            opens-preview
            :columns="columns"
            :ranked-by="{ key: 'netSales', direction: 'desc' }"
            :limit="LIMIT"
            :row-noun="ROW_NOUN[view]"
            :children="grouped ? children : undefined"
            :marker="marker"
            :group-badge="badge"
            :empty-message="
                search.trim()
                    ? 'No items or categories match the search.'
                    : undefined
            "
        >
            <template #cell-group="{ row }">
                <MenuGroupBadge
                    v-if="groups[row.key] && !isGroup(row)"
                    :group="groups[row.key]!"
                />
                <template v-else>—</template>
            </template>
        </FigureTable>
    </Panel>
</template>
