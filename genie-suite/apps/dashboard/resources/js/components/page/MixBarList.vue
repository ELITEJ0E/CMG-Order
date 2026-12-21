<script setup lang="ts">
import { computed } from 'vue';
import FigureTable from '@/components/page/FigureTable.vue';
import type { FigureColumn } from '@/components/page/FigureTable.vue';
import type { MetricFormat } from '@/data/metrics';
import { __ } from '@/i18n';
import { formatPercent } from '@/lib/format';
import { formatByKind } from '@/lib/metrics';

export interface MixRow {
    key: string;
    label: string;
    value: number;
    /** Share of the total, 0–100. */
    sharePct: number;
}

/**
 * A mix (IA v0.3 Channel / Order Type / Daypart / Payment Method) as the
 * Sales page's cards draw it (hi-fi v1.2 `.m1-barlist`): every row numbered,
 * its share as a bar behind the name, then the figure and the share, ranked
 * by the figure. No sorting: the card opens the mix's page. In a card of a
 * set height, the rows that fit, then Show All.
 */
const props = withDefaults(
    defineProps<{
        rows: MixRow[];
        dimensionLabel: string;
        valueLabel?: string;
        format?: MetricFormat;
        emptyMessage?: string;
        /** What the rows are, for Show All: "Dayparts". */
        rowNoun?: string;
    }>(),
    {
        valueLabel: 'Net Sales',
        format: 'currency',
        emptyMessage: undefined,
        rowNoun: undefined,
    },
);

const ranked = computed(() =>
    [...props.rows].sort((a, b) => b.value - a.value),
);

const columns = computed<FigureColumn<MixRow>[]>(() => [
    {
        key: 'value',
        label: __(props.valueLabel),
        text: (row) => formatByKind(props.format, row.value),
        value: (row) => row.value,
    },
    {
        key: 'share',
        label: __('Share'),
        text: (row) => formatPercent(row.sharePct),
        value: (row) => row.sharePct,
    },
]);
</script>

<template>
    <FigureTable
        class="mix-bars"
        :rows="ranked"
        :row-key="(row) => row.key"
        :name-label="dimensionLabel"
        :name="(row) => row.label"
        :columns="columns"
        :size="(row) => row.sharePct"
        :ranked-by="{ key: 'value', direction: 'desc' }"
        :sortable="false"
        :limit="0"
        numbered
        :row-noun="rowNoun"
        :empty-message="emptyMessage"
    />
</template>
