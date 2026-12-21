<script setup lang="ts">
import { IconSearch, IconX } from '@tabler/icons-vue';
import { useResizeObserver } from '@vueuse/core';
import { computed, ref, useTemplateRef } from 'vue';
import EditColumns from '@/components/page/EditColumns.vue';
import type { EditableColumn } from '@/components/page/EditColumns.vue';
import FigureTable from '@/components/page/FigureTable.vue';
import type { FigureColumn } from '@/components/page/FigureTable.vue';
import { Panel } from '@/components/panel';
import { useDetailPreview } from '@/composables/useDetailPreview';
import { useRememberedState } from '@/composables/useRememberedState';
import type { MetricId } from '@/data/metrics';
import { __ } from '@/i18n';
import {
    filterOutlets,
    outletRows,
    outletsCount,
    regionOptions,
} from '@/lib/all-outlets';
import type { OutletRow } from '@/lib/all-outlets';
import { formatNumber, formatPercent } from '@/lib/format';
import { changePctCell, formatMetric } from '@/lib/metrics';
import type {
    OutletOperationsRowData,
    OutletSalesRowData,
} from '@/types/generated/Outlets';

/**
 * All Outlets' table (hi-fi v1.2, HITL 45 a): every outlet in scope. Search Outlets reads names and ids; Region's header
 * sorts by region and filters to the regions ticked; Edit Columns lists the
 * figures under Outlet, Sales, Operations and Costs. vs Target and Labour %
 * read No data until their sources exist. The prototype's Format, Opened,
 * Delivery Share, Same-Store Growth and Member Sales Share columns have no
 * source here yet (deviations.md).
 */
const props = defineProps<{
    sales: OutletSalesRowData[];
    operations: OutletOperationsRowData[];
}>();

const LIMIT = 20;

type Column = FigureColumn<OutletRow> & { section: string };

/** A figure from the outlet's sales, formatted as its measure. */
function salesFigure(
    key: string,
    label: string,
    id: MetricId,
    value: (sales: OutletSalesRowData) => number | null,
): Column {
    const read = (row: OutletRow) => (row.sales ? value(row.sales) : null);

    return {
        key,
        label,
        section: __('Sales'),
        text: (row) => formatMetric(id, read(row)),
        value: read,
    };
}

/** A figure from the outlet's operations, formatted as its measure. */
function operationsFigure(
    label: string,
    id: MetricId,
    value: (operations: OutletOperationsRowData) => number | null,
): Column {
    const read = (row: OutletRow) =>
        row.operations ? value(row.operations) : null;

    return {
        key: id,
        label,
        section: __('Operations'),
        text: (row) => formatMetric(id, read(row)),
        value: read,
    };
}

/** Recipe cost over gross sales: what is not gross margin. */
function idealFoodCost(row: OutletRow): number | null {
    const margin = row.sales?.grossMarginPct;

    return margin === null || margin === undefined ? null : 100 - margin;
}

/** In the prototype's order: the outlet, then Sales, Operations and Costs. */
const COLUMNS = computed<Column[]>(() => [
    {
        key: 'region',
        label: __('Region'),
        section: __('Outlet'),
        align: 'start',
        text: (row) => row.region,
        value: (row) => row.region,
        filter: {
            noun: __('regions'),
            options: regionOptions(all.value),
            selected: state.regions,
            change: (selected) => {
                state.regions = selected;
            },
        },
    },
    salesFigure('orders', __('Orders'), 'orders', (sales) => sales.orders),
    salesFigure(
        'netSales',
        __('Net Sales'),
        'netSales',
        (sales) => sales.netSales,
    ),
    salesFigure(
        'grossProfit',
        __('Gross Profit'),
        'grossProfit',
        (sales) => sales.grossProfit,
    ),
    {
        key: 'grossMargin',
        label: __('Gross Margin %'),
        section: __('Sales'),
        text: (row) => formatPercent(row.sales?.grossMarginPct ?? null),
        value: (row) => row.sales?.grossMarginPct ?? null,
    },
    {
        key: 'change',
        label: __('Change'),
        section: __('Sales'),
        change: (row) => changePctCell(row.sales?.changePct ?? null),
        value: (row) => row.sales?.changePct ?? null,
    },
    salesFigure('aov', __('AOV'), 'aov', (sales) =>
        sales.orders > 0 ? sales.netSales / sales.orders : null,
    ),
    {
        key: 'vsTarget',
        label: __('vs Target'),
        section: __('Sales'),
        noData: true,
    },
    operationsFigure(__('Prep Time'), 'prepTime', (ops) => ops.prepTime),
    operationsFigure(
        __('Fulfilment Rate'),
        'fulfillmentRate',
        (ops) => ops.fulfillmentRate,
    ),
    operationsFigure(
        __('Cancellation Rate'),
        'cancellationRate',
        (ops) => ops.cancellationRate,
    ),
    operationsFigure(__('Refund Rate'), 'refundRate', (ops) => ops.refundRate),
    operationsFigure(__('Serve Time'), 'serveTime', (ops) => ops.serveTime),
    operationsFigure(
        __('Delivery Time'),
        'deliveryTime',
        (ops) => ops.deliveryTime,
    ),
    {
        key: 'daysNotReported',
        label: __('Days Not Reported'),
        section: __('Operations'),
        text: (row) =>
            row.operations ? formatNumber(row.operations.daysNotReported) : '—',
        value: (row) => row.operations?.daysNotReported ?? null,
    },
    {
        key: 'idealFoodCost',
        label: __('Ideal Food Cost %'),
        section: __('Costs'),
        text: (row) => formatPercent(idealFoodCost(row)),
        value: idealFoodCost,
    },
    {
        key: 'labourPct',
        label: __('Labour %'),
        section: __('Costs'),
        noData: true,
    },
]);

/** The prototype's ticks: Region, the Sales figures and four Operations rates. */
const DEFAULT_COLUMNS = [
    'region',
    'orders',
    'netSales',
    'grossProfit',
    'grossMargin',
    'change',
    'prepTime',
    'fulfillmentRate',
    'cancellationRate',
    'refundRate',
];

const EDITABLE = computed<EditableColumn[]>(() =>
    COLUMNS.value.map(({ key, label, section }) => ({ key, label, section })),
);

const state = useRememberedState(
    {
        open: false,
        columns: [...DEFAULT_COLUMNS],
        regions: [] as string[],
    },
    'Outlets/all-outlets',
);

const search = ref('');

const all = computed(() => outletRows(props.sales, props.operations));

const rows = computed(() =>
    filterOutlets(all.value, search.value, state.regions),
);

const columns = computed(() =>
    COLUMNS.value.filter((column) => state.columns.includes(column.key)),
);

/** The table, which knows how many rows it shows: fewer than LIMIT in a card. */
const table = useTemplateRef<{ shownRows: number }>('table');

const count = computed(() =>
    outletsCount(
        table.value?.shownRows ??
            (state.open
                ? rows.value.length
                : Math.min(LIMIT, rows.value.length)),
        rows.value.length,
    ),
);

const { previewHref } = useDetailPreview();

function outletHref(outlet: OutletRow): string {
    return previewHref({ kind: 'outlet', key: outlet.id }, outlet.name);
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
        :title="__('All Outlets')"
        panel-class="wt-card"
        :style="{ '--wt-bar-h': `${barHeight}px` }"
    >
        <template #actions>
            <p class="wt-count" role="status">{{ count }}</p>
        </template>

        <div ref="bar" class="wt-bar">
            <div class="wt-search">
                <IconSearch class="wt-search-icon" aria-hidden="true" />
                <input
                    v-model="search"
                    type="search"
                    class="wt-search-input"
                    :placeholder="__('Search Outlets')"
                    :aria-label="__('Search Outlets')"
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
            <button
                v-if="state.regions.length > 0"
                type="button"
                class="wt-clear"
                @click="state.regions = []"
            >
                {{ __('Clear Filters') }}
            </button>
            <div class="wt-acts">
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
            class="wt-table"
            :rows="rows"
            :row-key="(row) => row.id"
            :name-label="__('Outlet')"
            :name="(row) => row.name"
            :href="outletHref"
            opens-preview
            :columns="columns"
            :ranked-by="{ key: 'netSales', direction: 'desc' }"
            :limit="LIMIT"
            :row-noun="__('Outlets')"
            :empty-message="
                search.trim() || state.regions.length > 0
                    ? __('No outlets match the search and filters.')
                    : undefined
            "
        />
    </Panel>
</template>
