<script setup lang="ts">
import { VisAxis, VisStackedBar, VisXYContainer } from '@unovis/vue';
import { computed } from 'vue';
import { buildAxisTicks, formatCompactCount } from '../../lib/charts/chart-axis';
import { midfiNcTipHtml } from '../../lib/charts/midfi-tip';
import type { MidfiNcTipRow } from '../../lib/charts/midfi-tip';
import {
    MIDFI_XY_CROSSHAIR,
    MIDFI_XY_TOOLTIP,
    midfiXyTooltipTemplate,
    resolveUnovisDatum,
} from '../../lib/charts/unovis-xy-tooltip';
import type { ChartConfig } from '../chart';
import { ChartContainer, ChartCrosshair, ChartTooltip } from '../chart';
import TrendLegend from './TrendLegend.vue';
import type { TrendLegendItem } from './TrendLegend.vue';

/** One stacked series: a value per bin, in the bins' order. */
export type StackedHistogramSeries = {
    key: string;
    label: string;
    color: string;
    values: number[];
};

/**
 * A distribution in bins, each bar stacked by series: Members by days since
 * their last Visit, stacked by Lifecycle Stage. Series stack in the order
 * given, the first at the baseline. A 1px surface stroke parts the segments.
 */
const props = withDefaults(
    defineProps<{
        /** One per bin, as the axis and the tooltip's heading show it. */
        labels: string[];
        series: StackedHistogramSeries[];
        /** The tooltip's row for the bar's total; none when omitted. */
        totalLabel?: string;
        valueFormatter?: (value: number) => string;
        maxXTicks?: number;
        /**
         * The axis's own label for each bin, '' for none, when it reads shorter than the tooltip's (`0` for
         * "0–6 days"); otherwise the labels, thinned to `maxXTicks`.
         */
        axisLabels?: string[];
        /** Bars and their labels alone: no y-axis, gridlines or axis line (CDP hi-fi `recency-detail.html` `.tchart`). */
        bare?: boolean;
        /** The legend under the bars as square keys, with the `note` slot at its right (the prototype's `.lkey`). */
        legendBelow?: boolean;
    }>(),
    {
        totalLabel: undefined,
        valueFormatter: formatCompactCount,
        maxXTicks: 12,
        axisLabels: undefined,
        bare: false,
        legendBelow: false,
    },
);

defineSlots<{
    /** How to read the chart, at the right of a legend under it. */
    note?: () => unknown;
}>();

type HistogramDatum = { x: number; label: string; values: Record<string, number>; total: number };

const data = computed<HistogramDatum[]>(() =>
    props.labels.map((label, index) => {
        const values: Record<string, number> = {};

        for (const entry of props.series) {
            values[entry.key] = entry.values[index] ?? 0;
        }

        return { x: index, label, values, total: Object.values(values).reduce((sum, value) => sum + value, 0) };
    }),
);

const ticks = computed(() => buildAxisTicks(Math.max(0, ...data.value.map((datum) => datum.total))));
const yDomain = computed<[number, number]>(() => [0, ticks.value[0] || 1]);

const x = (d: HistogramDatum) => d.x;
const y = computed(() => props.series.map((entry) => (d: HistogramDatum) => d.values[entry.key] ?? 0));
const colors = computed(() => props.series.map((entry) => entry.color));

const tickStep = computed(() => Math.max(1, Math.ceil(data.value.length / props.maxXTicks)));
const xTicks = computed(() => {
    if (props.axisLabels) {
        return data.value.filter((datum) => (props.axisLabels?.[datum.x] ?? '') !== '').map((datum) => datum.x);
    }

    const ticks = data.value.filter((datum) => datum.x % tickStep.value === 0).map((datum) => datum.x);
    const last = data.value.length - 1;

    return last >= 0 && !ticks.includes(last) ? [...ticks, last] : ticks;
});

const formatXTick = (tick: number | Date): string => {
    const index = Math.round(Number(tick));

    return (props.axisLabels ? props.axisLabels[index] : data.value[index]?.label) ?? '';
};
const formatYTick = (tick: number | Date): string => props.valueFormatter(Number(tick));

const chartConfig = computed<ChartConfig>(() =>
    Object.fromEntries(props.series.map((entry) => [entry.key, { label: entry.label, color: entry.color }])),
);

const legend = computed<TrendLegendItem[]>(() => props.series.map((entry) => ({ label: entry.label, swatch: 'fill', color: entry.color })));

function tipHtml(datum: HistogramDatum): string {
    // Top of the stack first, as the bar reads.
    const rows: MidfiNcTipRow[] = [...props.series]
        .reverse()
        .filter((entry) => (datum.values[entry.key] ?? 0) > 0)
        .map((entry) => ({ key: entry.label, value: props.valueFormatter(datum.values[entry.key] ?? 0) }));

    if (props.totalLabel) {
        rows.push({ key: props.totalLabel, value: props.valueFormatter(datum.total) });
    }

    return midfiNcTipHtml(datum.label, rows);
}

const isDatum = (value: unknown): value is HistogramDatum =>
    value !== null && typeof value === 'object' && 'values' in value && 'total' in value;

const tooltipTemplate = midfiXyTooltipTemplate(
    (raw, xValue) => resolveUnovisDatum(raw, xValue, data.value, isDatum),
    tipHtml,
);
</script>

<template>
    <div v-if="data.length > 0" class="midfi-trend midfi-trend--snap midfi-histogram flex flex-col gap-2" :class="{ 'midfi-histogram--bare': bare }">
        <TrendLegend v-if="!legendBelow" :items="legend" />
        <ChartContainer :config="chartConfig" cursor class="midfi-trendwrap h-auto w-full **:data-vis-xy-container:min-h-0">
            <VisXYContainer :data="data" :y-domain="yDomain" :padding="{ top: 8, bottom: 4, left: 0, right: bare ? 0 : 8 }">
                <VisStackedBar :x="x" :y="y" :color="colors" :bar-padding="0.12" :rounded-corners="2" />
                <VisAxis v-if="!bare" type="y" :tick-values="ticks" :tick-format="formatYTick" :grid-line="true" :tick-line="false" :domain-line="false" />
                <VisAxis type="x" :tick-values="xTicks" :tick-format="formatXTick" :grid-line="false" :tick-line="!bare" :domain-line="!bare" />
                <ChartTooltip v-bind="MIDFI_XY_TOOLTIP" />
                <ChartCrosshair v-bind="MIDFI_XY_CROSSHAIR" :template="tooltipTemplate" :x="x" :y="y" :color="colors" />
            </VisXYContainer>
        </ChartContainer>
        <div v-if="legendBelow" class="midfi-hist-key">
            <span v-for="entry in series" :key="entry.key"><i :style="{ background: entry.color }" aria-hidden="true" />{{ entry.label }}</span>
            <span v-if="$slots.note" class="midfi-hist-note"><slot name="note" /></span>
        </div>
    </div>
</template>
