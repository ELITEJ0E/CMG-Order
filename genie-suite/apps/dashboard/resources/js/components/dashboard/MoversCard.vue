<script setup lang="ts">
import { computed, ref } from 'vue';
import FigureTable from '@/components/page/FigureTable.vue';
import type { FigureColumn } from '@/components/page/FigureTable.vue';
import SegmentedSwitch from '@/components/page/SegmentedSwitch.vue';
import { Panel } from '@/components/panel';
import { useDetailPreview } from '@/composables/useDetailPreview';
import { usePeriodPhrase } from '@/composables/useEmptyLine';
import { __ } from '@/i18n';
import { formatNumber, formatPercent } from '@/lib/format';
import { changePctCell } from '@/lib/metrics';
import type { MenuMoverRowData } from '@/types/generated/Menu';

/**
 * Movers (hi-fi v0.1, My Dashboard): the items gaining or losing share of the
 * menu's units against the comparison period, so the menu's own trend is
 * taken out. Rising or Falling; each row opens the item's slide-in.
 */
const props = defineProps<{
    movers: Record<Way, MenuMoverRowData[]>;
}>();

type Way = 'rising' | 'falling';

const way = ref<Way>('rising');

const { previewHref } = useDetailPreview();

const rows = computed(() => props.movers[way.value]);

const columns: FigureColumn<MenuMoverRowData>[] = [
    {
        key: 'category',
        label: __('Category'),
        align: 'start',
        text: (row) => row.category,
    },
    {
        key: 'subcategory',
        label: __('Sub-category'),
        align: 'start',
        text: (row) => row.subcategory,
    },
    {
        key: 'units',
        label: __('Units'),
        text: (row) => formatNumber(row.units),
        value: (row) => row.units,
    },
    {
        key: 'share',
        label: __('Share'),
        text: (row) => formatPercent(row.unitSharePct),
        value: (row) => row.unitSharePct,
    },
    {
        key: 'shareChange',
        label: __('Share Change'),
        text: (row) =>
            __(':pts pts', {
                pts: `${row.unitShareChangePts > 0 ? '+' : ''}${formatNumber(row.unitShareChangePts, 2)}`,
            }),
        value: (row) => row.unitShareChangePts,
    },
    {
        key: 'change',
        label: __('Change'),
        change: (row) => changePctCell(row.unitsChangePct),
        value: (row) => row.unitsChangePct,
    },
];

const rankedBy = computed(() => ({
    key: 'shareChange',
    direction: way.value === 'rising' ? ('desc' as const) : ('asc' as const),
}));

const period = usePeriodPhrase();

/** Nothing moving is news of its own, so it says which way. */
const emptyText = computed(() =>
    way.value === 'rising'
        ? __('No item gained share of units :period.', { period: period.value })
        : __('No item lost share of units :period.', { period: period.value }),
);
</script>

<template>
    <Panel
        :title="__('Movers')"
        :tooltip="
            __('Items gaining or losing share of units against the menu trend')
        "
        panel-class="movers"
    >
        <template #actions>
            <SegmentedSwitch
                v-model="way"
                :aria-label="__('Movers')"
                :options="[
                    { value: 'rising', label: __('Rising') },
                    { value: 'falling', label: __('Falling') },
                ]"
            />
        </template>
        <FigureTable
            :key="way"
            :rows="rows"
            :row-key="(row) => row.key"
            :name-label="__('Item')"
            :name="(row) => row.name"
            :href="
                (row) => previewHref({ kind: 'item', key: row.key }, row.name)
            "
            opens-preview
            :size="(row) => row.units"
            :columns="columns"
            :ranked-by="rankedBy"
            :row-noun="__('Items')"
            :empty-message="emptyText"
        />
    </Panel>
</template>
