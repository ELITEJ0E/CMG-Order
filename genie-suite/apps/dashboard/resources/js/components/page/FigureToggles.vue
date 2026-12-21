<script setup lang="ts">
import DeltaCell from '@/components/dashboard/DeltaCell.vue';
import { useComparison } from '@/composables/useComparison';
import type { MetricId } from '@/data/metrics';
import { __ } from '@/i18n';
import { FIGURE_COLORS, metricAxis, togglePick } from '@/lib/figure-picks';
import { formatMetric, metricDefinition, metricTrend } from '@/lib/metrics';
import type { MetricData } from '@/types/generated/Shared';

/**
 * A detail trend's figure tabs (hi-fi v0.1 `.m1-ftab`): toggle buttons, each
 * in its own colour, that put their figure on the chart below. Several can
 * be on at once, on three scales at most (`togglePick`, HITL 43): the
 * details' figures come in three units, so all of them draw together. The
 * last stays on.
 * The v-model is the picked figures, in the order they were picked.
 */
const props = defineProps<{
    ids: MetricId[];
    metrics: Partial<Record<MetricId, MetricData | null>>;
    modelValue: MetricId[];
}>();

const { noData } = useComparison();

const emit = defineEmits<{
    'update:modelValue': [ids: MetricId[]];
}>();

function figure(id: MetricId, index: number) {
    const definition = metricDefinition(id);

    return {
        id,
        definition,
        color: FIGURE_COLORS[index % FIGURE_COLORS.length],
        value: definition.missingMart
            ? '—'
            : formatMetric(id, props.metrics[id]?.value),
        trend: metricTrend(id, props.metrics[id]),
    };
}

/** A scale each for money, a count and an average or a share. */
const SCALES = 3;

function toggle(id: MetricId) {
    emit(
        'update:modelValue',
        togglePick(props.modelValue, id, metricAxis, SCALES),
    );
}
</script>

<template>
    <div
        class="figure-tabs"
        role="group"
        :aria-label="__('Figures on the chart')"
    >
        <button
            v-for="item in ids.map(figure)"
            :key="item.id"
            type="button"
            class="figure-tab"
            :style="{ '--ft': item.color }"
            :aria-pressed="modelValue.includes(item.id)"
            @click="toggle(item.id)"
        >
            <span class="figure-tab-name">
                <i class="figure-tab-key" aria-hidden="true" />
                {{ __(item.definition.label) }}
            </span>
            <span class="metric-tab-row">
                <span class="metric-tab-value">{{ item.value }}</span>
                <DeltaCell
                    v-if="item.trend.percentage"
                    :value="item.trend.percentage"
                    :direction="item.trend.direction"
                    :better="item.definition.better"
                />
                <span v-else class="metric-tab-none">
                    {{
                        item.definition.missingMart
                            ? __('Data not available')
                            : noData
                    }}
                </span>
            </span>
        </button>
    </div>
</template>
