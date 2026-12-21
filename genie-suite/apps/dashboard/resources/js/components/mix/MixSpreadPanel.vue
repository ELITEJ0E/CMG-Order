<script setup lang="ts">
import { computed } from 'vue';
import FigureTable from '@/components/page/FigureTable.vue';
import type { FigureColumn } from '@/components/page/FigureTable.vue';
import SegmentedSwitch from '@/components/page/SegmentedSwitch.vue';
import { Panel } from '@/components/panel';
import { useDetailPreview } from '@/composables/useDetailPreview';
import { useRememberedState } from '@/composables/useRememberedState';
import { __ } from '@/i18n';
import { formatPercent, formatRinggit } from '@/lib/format';
import { MIX_PAGES } from '@/lib/mix';
import type { MixLens } from '@/lib/mix';
import type {
    MixSegmentRowData,
    MixSpreadRowData,
} from '@/types/generated/Sales';

/**
 * A mix page's third card (hi-fi v0.1 "Channel by Outlet"): each outlet's or
 * region's net sales split across the segments, a column per segment in the
 * first card's order, largest first. Outlets open their slide-in.
 */
const props = defineProps<{
    lens: MixLens;
    segments: MixSegmentRowData[];
    byOutlet: MixSpreadRowData[];
    byRegion: MixSpreadRowData[];
}>();

type Grouping = 'outlets' | 'regions';

const view = useRememberedState<{ grouping: Grouping }>(
    { grouping: 'outlets' },
    'mix-spread',
);

const { previewHref } = useDetailPreview();

const rows = computed(() =>
    view.grouping === 'regions' ? props.byRegion : props.byOutlet,
);

const segmentName = (segment: MixSegmentRowData) =>
    props.lens === 'daypart' ? __(segment.name) : segment.name;

const columns = computed<FigureColumn<MixSpreadRowData>[]>(() => [
    ...props.segments.map((segment) => ({
        key: `share:${segment.key}`,
        label: segmentName(segment),
        text: (row: MixSpreadRowData) =>
            formatPercent(row.shares[segment.key] ?? 0),
        value: (row: MixSpreadRowData) => row.shares[segment.key] ?? 0,
    })),
    {
        key: 'netSales',
        label: __('Total Net Sales'),
        text: (row) => formatRinggit(row.netSales),
        value: (row) => row.netSales,
    },
]);
</script>

<template>
    <Panel
        :title="
            __(':segment by Outlet', {
                segment: __(MIX_PAGES[lens].segment),
            })
        "
    >
        <template #actions>
            <SegmentedSwitch
                v-model="view.grouping"
                :aria-label="__('Group by')"
                :options="[
                    { value: 'outlets', label: __('Outlets') },
                    { value: 'regions', label: __('Regions') },
                ]"
            />
        </template>
        <FigureTable
            :key="view.grouping"
            :rows="rows"
            :row-key="(row) => row.key"
            :name-label="
                view.grouping === 'outlets' ? __('Outlet') : __('Region')
            "
            :name="(row) => row.name"
            :href="
                view.grouping === 'outlets'
                    ? (row) =>
                          previewHref(
                              { kind: 'outlet', key: row.key },
                              row.name,
                          )
                    : undefined
            "
            :opens-preview="view.grouping === 'outlets'"
            :size="(row) => row.netSales"
            :columns="columns"
            :ranked-by="{ key: 'netSales', direction: 'desc' }"
            :row-noun="
                view.grouping === 'outlets' ? __('Outlets') : __('Regions')
            "
        />
    </Panel>
</template>
