<script setup lang="ts">
import { CurveType } from '@unovis/ts';
import { VisLine, VisXYContainer } from '@unovis/vue';
import { computed } from 'vue';
import { MIDFI_SERIES, midfiSparkSentiment } from '../../lib/charts/midfi-dataviz';
import type { Sentiment } from '../../lib/charts/midfi-dataviz';
import type { ChartConfig } from '../chart';
import { ChartContainer } from '../chart';

const props = defineProps<{
    data: number[] | Record<string, number>;
    /** When set (e.g. [1, daysInMonth]), partial series only fills part of the width. */
    xDomain?: [number, number];
    /** KPI compare sentiment — colours the sparkline stroke. */
    sentiment?: Sentiment;
    /** The last point is today, still trading: its segment is dotted (endsToday). */
    endsToday?: boolean;
}>();

/** Square dots at the stroke width: dotted, apart from a comparison's dashes. */
const TODAY_DASH = [1.5, 1.5];

type SparklineDatum = {
    x: number;
    y: number;
};

const lineColor = computed(() =>
    props.sentiment
        ? midfiSparkSentiment(props.sentiment)
        : MIDFI_SERIES.spark,
);

const chartData = computed<SparklineDatum[]>(() => {
    if (!props.data) {
        return [];
    }

    if (Array.isArray(props.data)) {
        return props.data.map((value, index) => ({ x: index, y: value }));
    }

    return Object.entries(props.data)
        .map(([day, value]) => ({ x: Number(day), y: value }))
        .filter((datum) => Number.isFinite(datum.x))
        .sort((a, b) => a.x - b.x);
});

const chartConfig = computed<ChartConfig>(() => ({
    y: {
        label: 'Value',
        color: lineColor.value,
    },
}));

const yDomain = computed<[number, number] | undefined>(() => {
    if (chartData.value.length === 0) {
        return undefined;
    }

    const values = chartData.value.map((datum) => datum.y);
    const min = Math.min(...values);
    const max = Math.max(...values);

    if (min !== max) {
        return undefined;
    }

    // Keep a constant-zero series off the clip edge so a flat line stays visible.
    return min === 0 ? [-0.35, 1] : [min * 0.9, min * 1.1];
});

/** Where today's dotted segment starts: the point before today. */
const todayFromX = computed(() =>
    props.endsToday && chartData.value.length >= 2
        ? chartData.value.at(-2)!.x
        : undefined,
);

const x = (datum: SparklineDatum) => datum.x;
const ySettled = (datum: SparklineDatum) =>
    todayFromX.value === undefined || datum.x <= todayFromX.value
        ? datum.y
        : undefined;
const yToday = (datum: SparklineDatum) =>
    todayFromX.value !== undefined && datum.x >= todayFromX.value
        ? datum.y
        : undefined;
</script>

<template>
    <div
        v-if="chartData.length > 0"
        class="flex h-full min-h-0 min-w-0 flex-col justify-end overflow-hidden"
    >
        <ChartContainer
            :config="chartConfig"
            cursor
            class="aspect-auto h-full w-full justify-end **:data-vis-xy-container:min-h-0"
        >
            <VisXYContainer
                :data="chartData"
                :x-domain="xDomain"
                :y-domain="yDomain"
                :auto-margin="false"
                :padding="{ top: 2, bottom: 2, left: 0, right: 0 }"
            >
                <VisLine
                    :x="x"
                    :y="ySettled"
                    :color="lineColor"
                    :line-width="1.5"
                    :curve-type="CurveType.Linear"
                />
                <VisLine
                    v-if="todayFromX !== undefined"
                    :x="x"
                    :y="yToday"
                    :color="lineColor"
                    :line-width="1.5"
                    :line-dash-array="TODAY_DASH"
                    :curve-type="CurveType.Linear"
                />
            </VisXYContainer>
        </ChartContainer>
    </div>
</template>
