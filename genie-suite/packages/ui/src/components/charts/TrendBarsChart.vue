<script setup lang="ts">
import { CurveType } from '@unovis/ts';
import {
    VisAxis,
    VisGroupedBar,
    VisLine,
    VisScatter,
    VisXYContainer,
} from '@unovis/vue';
import { computed } from 'vue';
import {
    buildAxisTicks,
    formatCompactCount,
    scaleRateToBarDomain,
} from '../../lib/charts/chart-axis';
import { midfiNcTipHtml } from '../../lib/charts/midfi-tip';
import type { MidfiNcTipRow } from '../../lib/charts/midfi-tip';
import {
    MIDFI_XY_CROSSHAIR,
    MIDFI_XY_TOOLTIP,
    midfiXyTooltipTemplate,
    resolveUnovisDatum,
} from '../../lib/charts/unovis-xy-tooltip';
import type { ChartConfig } from '../chart';
import {
    ChartContainer,
    ChartCrosshair,
    ChartTooltip,
} from '../chart';
import type { TrendLegendSwatch } from './TrendLegend.vue';
import type { TrendLegendItem } from './TrendLegend.vue';
import TrendLegend from './TrendLegend.vue';

export type TrendBarsSeriesInput = {
    key: string;
    label: string;
    values: number[];
    color: string;
    swatch?: TrendLegendSwatch;
};

export type TrendBarsLineInput = {
    label: string;
    values: number[];
    color: string;
    swatch?: TrendLegendSwatch;
    format?: (value: number) => string;
};

const props = withDefaults(
    defineProps<{
        labels: string[];
        series: TrendBarsSeriesInput[];
        line?: TrendBarsLineInput;
        valueFormatter?: (value: number) => string;
        maxXTicks?: number;
    }>(),
    {
        valueFormatter: formatCompactCount,
        maxXTicks: 10,
    },
);

/** Midfi grouped W.trend: barW = min(groupW / (series.length + 1), 26). */
const MIDFI_BAR_MAX_WIDTH = 26;
const MIDFI_LINE_DOT_SIZE = 4;
const MIDFI_LINE_DOT_STROKE = 2;
const RATE_AXIS_TICKS = [100, 50, 0];

type TrendBarsDatum = {
    x: number;
    label: string;
    values: Record<string, number>;
    lineValue: number | null;
    scaledLineValue: number | null;
};

const hasLine = computed(() => Boolean(props.line));

const chartData = computed<TrendBarsDatum[]>(() =>
    props.labels.map((label, index) => {
        const values: Record<string, number> = {};

        for (const entry of props.series) {
            values[entry.key] = entry.values[index] ?? 0;
        }

        const lineValue = props.line?.values[index] ?? null;

        return {
            x: index,
            label,
            values,
            lineValue,
            scaledLineValue: null,
        };
    }),
);

const maxBarValue = computed(() => {
    const values = chartData.value.flatMap((datum) =>
        Object.values(datum.values),
    );

    return values.length > 0 ? Math.max(...values) : 0;
});

const axisTicks = computed(() => buildAxisTicks(maxBarValue.value));

const yMax = computed(() => axisTicks.value[0] ?? (maxBarValue.value || 1));

const chartDataWithLine = computed<TrendBarsDatum[]>(() =>
    chartData.value.map((datum) => ({
        ...datum,
        scaledLineValue:
            datum.lineValue === null
                ? null
                : scaleRateToBarDomain(datum.lineValue, yMax.value),
    })),
);

const yDomain = computed<[number, number]>(() => [0, yMax.value]);

const xDomain = computed<[number, number] | undefined>(() => {
    if (chartData.value.length === 0) {
        return undefined;
    }

    if (chartData.value.length === 1) {
        return [0, 1];
    }

    return [0, chartData.value.length - 1];
});

const groupMaxWidth = computed(
    () => MIDFI_BAR_MAX_WIDTH * (props.series.length + 1),
);

const x = (d: TrendBarsDatum) => d.x;

const yAccessors = computed(() =>
    props.series.map(
        (entry) => (d: TrendBarsDatum) => d.values[entry.key] ?? 0,
    ),
);

const barColors = computed(() => props.series.map((entry) => entry.color));

const yLine = (d: TrendBarsDatum) => d.scaledLineValue ?? 0;

const crosshairY = computed(() => {
    const accessors = [...yAccessors.value];

    if (hasLine.value) {
        accessors.push(yLine);
    }

    return accessors;
});

const crosshairColor = computed(() => {
    const colors = props.series.map((entry) => entry.color);

    if (hasLine.value && props.line) {
        colors.push(props.line.color);
    }

    return colors;
});

const plotPadding = computed(() => ({
    top: 8,
    bottom: 4,
    left: 0,
    right: hasLine.value ? 48 : 8,
}));

const xTickStep = computed(() =>
    Math.max(1, Math.ceil(chartData.value.length / props.maxXTicks)),
);

const visibleXTicks = computed(() => {
    const count = chartData.value.length;

    if (count === 0) {
        return new Set<number>();
    }

    const ticks = new Set<number>();

    for (let index = 0; index < count; index += xTickStep.value) {
        ticks.add(index);
    }

    ticks.add(count - 1);

    return ticks;
});

const xTickValues = computed(() =>
    chartData.value.length <= props.maxXTicks
        ? chartData.value.map((datum) => datum.x)
        : [...visibleXTicks.value],
);

const chartConfig = computed<ChartConfig>(() => {
    const config: ChartConfig = {};

    for (const entry of props.series) {
        config[entry.key] = {
            label: entry.label,
            color: entry.color,
        };
    }

    if (props.line) {
        config.line = {
            label: props.line.label,
            color: props.line.color,
        };
    }

    return config;
});

const formatXTick = (tick: number | Date): string => {
    const n = Math.round(typeof tick === 'number' ? tick : tick.valueOf());
    const datum = chartData.value.find((d) => d.x === n);

    if (!datum) {
        return '';
    }

    if (
        chartData.value.length > props.maxXTicks &&
        !visibleXTicks.value.has(n)
    ) {
        return '';
    }

    return datum.label;
};

const formatYTick = (tick: number | Date): string => {
    const n = typeof tick === 'number' ? tick : tick.valueOf();

    return props.valueFormatter(n);
};

const formatLineValue = (value: number): string =>
    props.line?.format?.(value) ?? `${Math.round(value)}%`;

function trendBarsTipHtml(datum: TrendBarsDatum): string {
    const rows: MidfiNcTipRow[] = props.series.map((entry) => ({
        key: entry.label,
        value: props.valueFormatter(datum.values[entry.key] ?? 0),
    }));

    if (props.line && datum.lineValue !== null) {
        rows.push({
            key: props.line.label,
            value: formatLineValue(datum.lineValue),
        });
    }

    return midfiNcTipHtml(datum.label, rows);
}

function isTrendBarsDatum(value: unknown): value is TrendBarsDatum {
    return (
        value !== null &&
        typeof value === 'object' &&
        'values' in value &&
        'label' in value
    );
}

const tooltipTemplate = midfiXyTooltipTemplate(
    (raw, xValue) =>
        resolveUnovisDatum(
            raw,
            xValue,
            chartDataWithLine.value,
            isTrendBarsDatum,
        ),
    trendBarsTipHtml,
);

/** Plain swatches take their series' colour; the styled ones (prev, spark, alt2…) keep Midfi's. */
const PLAIN_SWATCHES: TrendLegendSwatch[] = ['solid', 'fill'];

const legendItems = computed<TrendLegendItem[]>(() => {
    const items: TrendLegendItem[] = props.series.map((entry) => {
        const swatch = entry.swatch ?? 'solid';

        return { label: entry.label, swatch, color: PLAIN_SWATCHES.includes(swatch) ? entry.color : undefined };
    });

    if (props.line) {
        items.push({
            label: props.line.label,
            swatch: props.line.swatch ?? 'spark',
        });
    }

    return items;
});

const lastPointX = computed(() => chartDataWithLine.value.at(-1)?.x);

const pointSize = () => MIDFI_LINE_DOT_SIZE;
const pointColor = (d: TrendBarsDatum) =>
    d.x === lastPointX.value
        ? props.line?.color ?? 'var(--midfi-color-dataviz-spark)'
        : 'var(--midfi-color-surface-white)';
</script>

<template>
    <div
        v-if="chartData.length > 0"
        class="midfi-trend midfi-trend--snap flex flex-col gap-2"
    >
        <TrendLegend :items="legendItems" />

        <div class="midfi-trendbars relative">
            <ChartContainer
                :config="chartConfig"
                cursor
                class="midfi-trendwrap h-auto w-full shrink-0 justify-end **:data-vis-xy-container:min-h-0"
            >
                <VisXYContainer
                    :data="chartDataWithLine"
                    :x-domain="xDomain"
                    :y-domain="yDomain"
                    :padding="plotPadding"
                >
                    <VisGroupedBar
                        :x="x"
                        :y="yAccessors"
                        :color="barColors"
                        :group-max-width="groupMaxWidth"
                        :group-padding="0.1"
                        :bar-padding="0.2"
                        :rounded-corners="2"
                    />
                    <VisLine
                        v-if="hasLine"
                        :x="x"
                        :y="yLine"
                        :color="line?.color"
                        :line-width="2"
                        :curve-type="CurveType.Linear"
                    />
                    <VisScatter
                        v-if="hasLine"
                        :x="x"
                        :y="yLine"
                        :size="pointSize"
                        :color="pointColor"
                        :stroke-color="line?.color"
                        :stroke-width="MIDFI_LINE_DOT_STROKE"
                        cursor="pointer"
                    />
                    <VisAxis
                        type="y"
                        :tick-values="axisTicks"
                        :tick-format="formatYTick"
                        :grid-line="true"
                        :tick-line="false"
                        :domain-line="false"
                    />
                    <VisAxis
                        type="x"
                        :tick-format="formatXTick"
                        :tick-values="xTickValues"
                        :grid-line="false"
                        :tick-line="true"
                        :domain-line="true"
                    />
                    <ChartTooltip v-bind="MIDFI_XY_TOOLTIP" />
                    <ChartCrosshair
                        v-bind="MIDFI_XY_CROSSHAIR"
                        :template="tooltipTemplate"
                        :x="x"
                        :color="crosshairColor"
                        :y="crosshairY"
                    />
                </VisXYContainer>
            </ChartContainer>

            <div
                v-if="hasLine"
                class="midfi-trendbars-right-axis"
                aria-hidden="true"
            >
                <span
                    v-for="tick in RATE_AXIS_TICKS"
                    :key="tick"
                    class="midfi-trendbars-right-axis__tick"
                >
                    {{ tick }}%
                </span>
            </div>
        </div>
    </div>
</template>
