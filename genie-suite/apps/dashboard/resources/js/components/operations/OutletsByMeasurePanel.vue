<script setup lang="ts">
import { computed, ref } from 'vue';
import FigureTable from '@/components/page/FigureTable.vue';
import type { FigureColumn } from '@/components/page/FigureTable.vue';
import SegmentedSwitch from '@/components/page/SegmentedSwitch.vue';
import { Panel } from '@/components/panel';
import { useDetailPreview } from '@/composables/useDetailPreview';
import { __ } from '@/i18n';
import { formatNumber } from '@/lib/format';
import { formatMetric, metricDefinition } from '@/lib/metrics';
import { OPERATIONS_TABLES } from '@/lib/operations-tables';
import type {
    OperationsMeasure,
    OperationsTable,
} from '@/lib/operations-tables';
import type { TableSort } from '@/lib/table-sort';
import type { OutletOperationsRowData } from '@/types/generated/Outlets';

/**
 * An Operations page's outlet table (IA v0.3 Performance and Fulfilment):
 * every outlet in scope ranked on the selected measure, worst first.
 */
const props = defineProps<{
    table: OperationsTable;
    outlets: OutletOperationsRowData[];
}>();

const { previewHref } = useDetailPreview();

const page = computed(() => OPERATIONS_TABLES[props.table]);
const title = computed(() => __(page.value.title));

/** The orders each measure is worked out over. */
const ORDERS: Record<OperationsMeasure, keyof OutletOperationsRowData> = {
    prepTime: 'prepOrders',
    serveTime: 'serveOrders',
    deliveryTime: 'deliveryOrders',
    fulfillmentRate: 'placedOrders',
    cancellationRate: 'placedOrders',
    refundRate: 'placedOrders',
};

const selected = ref<OperationsMeasure>(page.value.measures[0].id);

const rows = computed(() => {
    const id = selected.value;
    const worseFirst = metricDefinition(id).better === 'higher' ? 1 : -1;

    return [...props.outlets].sort((a, b) => {
        const left = a[id];
        const right = b[id];

        if (left === null || right === null) {
            return left === right ? 0 : left === null ? 1 : -1;
        }

        return (left - right) * worseFirst || a.name.localeCompare(b.name);
    });
});

/** Worst first: the lowest rate where higher is better, else the highest. */
const rankedBy = computed<TableSort>(() => ({
    key: selected.value,
    direction:
        metricDefinition(selected.value).better === 'higher' ? 'asc' : 'desc',
}));

const columns = computed<FigureColumn<OutletOperationsRowData>[]>(() => {
    const id = selected.value;
    const definition = metricDefinition(id);

    return [
        {
            key: id,
            label: definition.format === 'duration' ? __('Time') : __('Rate'),
            text: (row) => formatMetric(id, row[id]),
            value: (row) => row[id],
        },
        {
            key: 'orders',
            label: __('Orders'),
            text: (row) => formatNumber(row[ORDERS[id]] as number),
            value: (row) => row[ORDERS[id]] as number,
        },
    ];
});
</script>

<template>
    <Panel :title="title" :tooltip="__(page.tooltip)">
        <template #actions>
            <SegmentedSwitch
                v-model="selected"
                :aria-label="title"
                :options="
                    page.measures.map(({ id, tab }) => ({
                        value: id,
                        label: __(tab),
                    }))
                "
            />
        </template>
        <FigureTable
            :rows="rows"
            :row-key="(row) => row.id"
            :name-label="__('Outlet')"
            :name="(row) => row.name"
            :href="
                (row) => previewHref({ kind: 'outlet', key: row.id }, row.name)
            "
            opens-preview
            :columns="columns"
            :ranked-by="rankedBy"
            :row-noun="__('Outlets')"
        />
    </Panel>
</template>
