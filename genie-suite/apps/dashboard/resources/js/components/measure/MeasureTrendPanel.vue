<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import CompareToggles from '@/components/measure/CompareToggles.vue';
import MeasureHead from '@/components/measure/MeasureHead.vue';
import FiguresTrendChart from '@/components/page/FiguresTrendChart.vue';
import type { TrendFigure } from '@/components/page/FiguresTrendChart.vue';
import { Panel } from '@/components/panel';
import type { MetricId } from '@/data/metrics';
import { __ } from '@/i18n';
import { statusColor, trendStatus } from '@/lib/change-status';
import { metricAxis, togglePick } from '@/lib/figure-picks';
import { formatMeasureFigure } from '@/lib/measure-page';
import { changeCell, metricDefinition, metricTrend } from '@/lib/metrics';
import type { DashboardFilterState } from '@/types/dashboard';
import type { MetricData } from '@/types/generated/Shared';

/**
 * A measure page's first card (hi-fi v0.1 `.m1-trend`): the period's figure
 * with its change, then the measure through the period against the
 * comparison period. With `compare`, the measures it can be set beside, in
 * order (hi-fi v1.2 Compare with): each ticked box draws its line in its own
 * colour, on the right scale when its unit differs. Two scales at most: a
 * third unit takes the place of the measures on the right.
 */
const props = defineProps<{
    id: MetricId;
    metric: MetricData;
    filters: DashboardFilterState;
    compare?: Partial<Record<MetricId, MetricData>>;
}>();

const definition = computed(() => metricDefinition(props.id));

const change = computed(() =>
    changeCell(
        definition.value.format,
        props.metric.value,
        props.metric.previous,
        definition.value.better,
    ),
);

/** The line takes the status of the change printed above it (hi-fi v1.2). */
const color = computed(() =>
    statusColor(
        trendStatus(
            metricTrend(props.id, props.metric),
            definition.value.better,
        ),
    ),
);

/** The boxes' colours, in order: cyan, magenta, amber (hi-fi v1.2). */
const COMPARE_COLORS = ['var(--d1)', 'var(--d2)', 'var(--d3)'];

const options = computed(() =>
    (Object.keys(props.compare ?? {}) as MetricId[]).map((id, index) => ({
        id,
        color: COMPARE_COLORS[index % COMPARE_COLORS.length],
    })),
);

const ticked = ref<MetricId[]>([]);

watch(
    () => props.id,
    () => {
        ticked.value = [];
    },
);

/** A box ticked or cleared; a third unit drops the right scale's measures. */
function pick(ids: MetricId[]) {
    const added = ids.find((id) => !ticked.value.includes(id));

    ticked.value = added
        ? togglePick([props.id, ...ticked.value], added, metricAxis).slice(1)
        : ids;
}

const figures = computed<TrendFigure[]>(() => [
    { id: props.id, metric: props.metric, color: color.value },
    ...options.value
        .filter(({ id }) => ticked.value.includes(id))
        .map(({ id, color }) => ({ id, metric: props.compare?.[id], color })),
]);
</script>

<template>
    <Panel :title="__(':measure Trend', { measure: __(definition.label) })">
        <div class="measure-trend">
            <MeasureHead
                :label="__(definition.label)"
                :value="metric.value"
                :figure="formatMeasureFigure(id, metric.value)"
                :change="change"
            />
            <FiguresTrendChart :figures="figures" :filters="filters" comparison>
                <template v-if="options.length" #aside>
                    <CompareToggles
                        :options="options"
                        :model-value="ticked"
                        @update:model-value="pick"
                    />
                </template>
            </FiguresTrendChart>
        </div>
    </Panel>
</template>
