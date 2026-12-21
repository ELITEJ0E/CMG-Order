<script setup lang="ts">
import { computed, ref, useId, watch } from 'vue';
import FiguresTrendChart from '@/components/page/FiguresTrendChart.vue';
import FigureToggles from '@/components/page/FigureToggles.vue';
import { Panel } from '@/components/panel';
import type { MetricId } from '@/data/metrics';
import { FIGURE_COLORS } from '@/lib/figure-picks';
import type { DashboardFilterState } from '@/types/dashboard';
import type { MetricData } from '@/types/generated/Shared';

/**
 * A detail's Trend card (hi-fi v1.2, Outlet Trend and Item Trend): its
 * figures as toggle tabs, each in its own colour, and the picked ones
 * through the period under them, one line each. The first starts picked.
 * One figure's key (it and its comparison) sits in the title row; several
 * have the tabs as their key.
 */
const props = defineProps<{
    title: string;
    ids: MetricId[];
    metrics: Partial<Record<MetricId, MetricData | null>>;
    filters: DashboardFilterState;
}>();

const picked = ref<MetricId[]>([props.ids[0]]);

/** The title row's place for the chart's key. */
const keyId = `trend-key-${useId()}`;

// Another set of figures starts again on its first.
watch(
    () => props.ids,
    (ids) => {
        if (!picked.value.every((id) => ids.includes(id))) {
            picked.value = [ids[0]];
        }
    },
);

const figures = computed(() =>
    picked.value.map((id) => ({
        id,
        metric: props.metrics[id],
        color: FIGURE_COLORS[props.ids.indexOf(id) % FIGURE_COLORS.length],
    })),
);
</script>

<template>
    <Panel :title="title" panel-class="detail-trend">
        <template #actions>
            <div :id="keyId" class="detail-trend-key" />
        </template>
        <FigureToggles v-model="picked" :ids="ids" :metrics="metrics" />
        <FiguresTrendChart
            :figures="figures"
            :filters="filters"
            :legend-to="`#${keyId}`"
        />
    </Panel>
</template>
