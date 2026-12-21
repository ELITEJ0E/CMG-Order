<script
    setup
    lang="ts"
    generic="T extends { key: string; name: string }, D extends string"
>
import { computed } from 'vue';
import FigureTable from '@/components/page/FigureTable.vue';
import type { FigureColumn } from '@/components/page/FigureTable.vue';
import SegmentedSwitch from '@/components/page/SegmentedSwitch.vue';
import { Panel } from '@/components/panel';
import { useDetailPreview } from '@/composables/useDetailPreview';
import { useRememberedState } from '@/composables/useRememberedState';
import { __ } from '@/i18n';
import type { TableSort } from '@/lib/table-sort';

/** A segment's switch label, row noun and first column: Outlets, Outlets, Outlet. */
export interface SegmentLabels {
    label: string;
    noun: string;
    column: string;
}

/**
 * A measure page's breakdown with columns of its own (hi-fi v0.1
 * `.m1-breakdown`): a switch between the segments the page sends, and the
 * rows of the one chosen. The switch is remembered per measure; outlet rows
 * open their slide-in.
 */
const props = withDefaults(
    defineProps<{
        title: string;
        /** The rows by segment, in the switch's order. */
        breakdowns: Partial<Record<D, T[]>>;
        /** Each segment's switch label, row noun and first column. */
        labels: Record<D, SegmentLabels>;
        columns: FigureColumn<T>[];
        /** The order the rows open in; as sent when not given. */
        rankedBy?: TableSort;
        /** Off for rows with an order of their own, such as tiers. */
        sortable?: boolean;
        /** Where the switch is remembered: the measure's id. */
        rememberAs: string;
        emptyMessage?: string;
    }>(),
    {
        rankedBy: undefined,
        sortable: true,
        emptyMessage: undefined,
    },
);

const dimensions = computed(() => Object.keys(props.breakdowns) as D[]);
const view = useRememberedState<{ dimension: D | null }>(
    { dimension: null },
    `measure-breakdown:${props.rememberAs}`,
);
const dimension = computed<D | undefined>(() =>
    view.dimension !== null && dimensions.value.includes(view.dimension)
        ? view.dimension
        : dimensions.value[0],
);

const { previewHref } = useDetailPreview();
const outlets = computed(() => dimension.value === 'outlets');
</script>

<template>
    <Panel :title="title">
        <template v-if="dimension && dimensions.length > 1" #actions>
            <SegmentedSwitch
                :model-value="dimension"
                :aria-label="__('Break down by')"
                :options="
                    dimensions.map((value) => ({
                        value,
                        label: __(labels[value].label),
                    }))
                "
                @update:model-value="view.dimension = $event as D"
            />
        </template>
        <FigureTable
            :key="dimension"
            :rows="dimension ? (breakdowns[dimension] ?? []) : []"
            :row-key="(row) => row.key"
            :name-label="__(labels[dimension!].column)"
            :name="(row) => row.name"
            :href="
                outlets
                    ? (row) =>
                          previewHref(
                              { kind: 'outlet', key: row.key },
                              row.name,
                          )
                    : undefined
            "
            :opens-preview="outlets"
            :columns="columns"
            :ranked-by="rankedBy"
            :sortable="sortable"
            :row-noun="dimension ? __(labels[dimension].noun) : undefined"
            :empty-message="emptyMessage"
        />
    </Panel>
</template>
