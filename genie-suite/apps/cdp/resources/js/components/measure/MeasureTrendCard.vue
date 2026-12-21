<script setup lang="ts">
import type { Change } from '@/change';
import TrendChart from '@/components/charts/TrendChart.vue';
import type { TrendLine } from '@/components/charts/TrendChart.vue';
import Panel from '@/components/page/Panel.vue';
import { __ } from '@/i18n';
import type { ChartPoint } from '@/trend';
import MeasureHead from './MeasureHead.vue';

/**
 * A measure page's first card (the design system's: the Dashboard's `components/measure/MeasureTrendPanel.vue`;
 * CDP hi-fi v1.0 `shell.js` `trendPage` with v1.2's conventions): "<Figure> Trend", the period's figure with its
 * change, then one row with the key at the left (the figure, the period before, each line beside it) and Compare
 * with at the right (the `compare` slot), then the line with no area, the period before dashed.
 */
defineProps<{
    /** The figure's name: "Vouchers Used". */
    measure: string;
    /** The period's figure, printed. */
    figure: string;
    change: Change | null;
    /** Beside the change: "vs prev 28 days"; shown only with one. */
    against?: string;
    /** In the change's place when there is none: "in the chosen dates". */
    note?: string;
    points: ChartPoint[];
    /** The x-axis label steps for the points' interval (`intervalSteps`). */
    labelSteps?: readonly number[];
    /** The figure first, with the period before; then each line set beside it. */
    lines: TrendLine[];
    /** The left axis's labels: the figure's. A line in another unit brings its own (`TrendLine` `scale`, `axis`). */
    axisLabel: (value: number) => string;
    /** What the chart shows, for a screen reader. */
    label: string;
    /** Said in place of the chart when nothing was counted in the chosen dates. */
    empty?: string | null;
    /** The dashed line's key: the period's comparison (`comparisonLegend`); "Previous Period" without one. */
    previousLabel?: string;
}>();

defineSlots<{
    /** Compare with: the figures and records the trend can be set beside. */
    compare?: () => unknown;
}>();
</script>

<template>
    <Panel :title="__(':measure Trend', { measure })" data-test="measure-trend">
        <div class="measure-trend">
            <MeasureHead :figure="figure" :change="change" :against="against" :note="note" />
            <p v-if="empty" class="data-tbl-empty" data-test="trend-empty">{{ empty }}</p>
            <TrendChart v-else :points="points" :label-steps="labelSteps" :lines="lines" :axis-label="axisLabel" :previous-label="previousLabel ?? __('Previous Period')" :label="label">
                <template v-if="$slots.compare" #aside>
                    <slot name="compare" />
                </template>
            </TrendChart>
        </div>
    </Panel>
</template>
