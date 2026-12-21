<script setup lang="ts">
import { computed } from 'vue';
import TrendChart from '@/components/charts/TrendChart.vue';
import MeasureHead from '@/components/measure/MeasureHead.vue';
import { Panel, PanelEmpty } from '@/components/panel';
import type { MetricId } from '@/data/metrics';
import { __ } from '@/i18n';
import { changeStatus, signedChange, statusColor } from '@/lib/change-status';
import { formatMeasureFigure } from '@/lib/measure-page';
import { changeCell, formatMetric, metricDefinition } from '@/lib/metrics';
import { axisLabel } from '@/lib/trend-chart';
import type { ChartPoint } from '@/lib/trend-chart';
import type { MonthPointData } from '@/types/generated/Rewards';
import type { MetricData } from '@/types/generated/Shared';

/**
 * A measure page's first card when its trend is monthly (hi-fi v0.1
 * `member-vs-non-member-order-value`, `points-outstanding`): the period's
 * figure with its change, then the measure month by month over the 12
 * months to the period's. No comparison line: the months already run back
 * a year.
 */
const props = defineProps<{
    id: MetricId;
    metric: MetricData;
    months: MonthPointData[];
    /** The card's title, when not ":measure Trend". */
    title?: string;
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

/** A point a month: its first day to its last. */
const points = computed<ChartPoint[]>(() =>
    props.months.map(({ month }) => {
        const [year, number] = month.split('-').map(Number);
        const last = new Date(Date.UTC(year, number, 0)).getUTCDate();

        return { start: `${month}-01`, end: `${month}-${last}`, hour: null };
    }),
);

const lines = computed(() => [
    {
        key: props.id,
        label: __(definition.value.label),
        // The status of the change printed above it (hi-fi v1.2).
        color: statusColor(
            changeStatus(
                signedChange(change.value.value, change.value.direction),
                definition.value.better,
            ),
        ),
        values: props.months.map((point) => point.value),
        format: (value: number) => formatMetric(props.id, value),
    },
]);
</script>

<template>
    <Panel
        :title="
            title ?? __(':measure Trend', { measure: __(definition.label) })
        "
    >
        <div class="measure-trend">
            <MeasureHead
                :label="__(definition.label)"
                :value="metric.value"
                :figure="formatMeasureFigure(id, metric.value)"
                :change="change"
            />
            <PanelEmpty
                v-if="months.length === 0"
                variant="inline"
                :message="__('No data for this period.')"
            />
            <TrendChart
                v-else
                :points="points"
                interval="month"
                :lines="lines"
                :axis-label="
                    (value: number) => axisLabel(definition.format, value)
                "
                :legend="false"
                :label="
                    __(':measure by month', {
                        measure: __(definition.label),
                    })
                "
            />
        </div>
    </Panel>
</template>
