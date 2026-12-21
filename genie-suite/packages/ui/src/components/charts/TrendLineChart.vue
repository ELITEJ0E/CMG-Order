<script setup lang="ts">
import { CurveType } from '@unovis/ts';
import {
    VisArea,
    VisAxis,
    VisLine,
    VisScatter,
    VisXYContainer,
} from '@unovis/vue';
import { computed } from 'vue';
import { buildAxisTicks, buildRangeAxisTicks, formatAxisCurrency } from '../../lib/charts/chart-axis';
import { midfiDeltaChip, midfiNcTipHtml } from '../../lib/charts/midfi-tip';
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
import type { TrendLegendItem } from './TrendLegend.vue';
import TrendLegend from './TrendLegend.vue';

export type TrendSeriesInput = (number | null)[] | Record<string, number>;

const props = withDefaults(
    defineProps<{
        series: TrendSeriesInput;
        comparisonSeries?: (number | null)[];
        labels?: string[];
        xDomain?: [number, number];
        valueFormatter?: (value: number) => string;
        primaryLabel: string;
        comparisonLabel: string;
        /** The legend's label for today's dotted segment (`endsToday`). */
        todayLabel?: string;
        /** The tooltip's label for the change against the comparison; without it, the comparison's value is shown. */
        deltaLabel?: string;
        /** When true, render flat lines only (no area fill) — Midfi `data-flat`. */
        flat?: boolean;
        /** Label every data point on the x-axis (Midfi sales trend day grain). */
        allXTicks?: boolean;
        /** Draw a hoverable dot per primary-series point (Midfi `.nc-dot`). */
        showPoints?: boolean;
        /** When false, y-axis uses data min–max band (Midfi prep-time lines). */
        zeroBase?: boolean;
        /** Extra tooltip rows for the hovered point (0-based series index). */
        tooltipExtraRows?: (index: number) => MidfiNcTipRow[];
        /** The primary series' last point is today, still trading: its segment is dotted (endsToday). */
        endsToday?: boolean;
    }>(),
    {
        todayLabel: undefined,
        deltaLabel: undefined,
        valueFormatter: formatAxisCurrency,
        zeroBase: true,
    },
);

type TrendPoint = {
    x: number;
    y: number | null;
};

type TrendDatum = {
    x: number;
    label: string;
    thisPeriod: number | null;
    prevPeriod: number | null;
};

const PRIMARY_COLOR = 'var(--midfi-color-dataviz-bar)';
const COMPARISON_COLOR = 'var(--midfi-color-dataviz-bar2)';
/** Square dots at the stroke width, apart from the comparison's [5, 4] dashes. */
const TODAY_DASH = [2, 3];

function toPoints(data: TrendSeriesInput): TrendPoint[] {
    if (Array.isArray(data)) {
        return data.map((value, index) => ({ x: index + 1, y: value }));
    }

    return Object.entries(data)
        .map(([key, value]) => ({ x: Number(key), y: value }))
        .filter((point) => Number.isFinite(point.x))
        .sort((a, b) => a.x - b.x);
}

const primaryPoints = computed(() => toPoints(props.series));

const comparisonPoints = computed<TrendPoint[]>(() => {
    if (!props.comparisonSeries?.length) {
        return [];
    }

    return props.comparisonSeries.map((value, index) => ({
        x: index + 1,
        y: value,
    }));
});

const chartData = computed<TrendDatum[]>(() => {
    const byX = new Map<number, TrendDatum>();

    for (const point of primaryPoints.value) {
        byX.set(point.x, {
            x: point.x,
            label: props.labels?.[point.x - 1] ?? String(point.x),
            thisPeriod: point.y,
            prevPeriod: null,
        });
    }

    for (const point of comparisonPoints.value) {
        const existing = byX.get(point.x);

        if (existing) {
            existing.prevPeriod = point.y;
            continue;
        }

        byX.set(point.x, {
            x: point.x,
            label: props.labels?.[point.x - 1] ?? String(point.x),
            thisPeriod: null,
            prevPeriod: point.y,
        });
    }

    return [...byX.values()].sort((a, b) => a.x - b.x);
});

const hasComparison = computed(() => comparisonPoints.value.length > 0);

const resolvedXDomain = computed<[number, number] | undefined>(() => {
    if (props.xDomain) {
        return props.xDomain;
    }

    if (chartData.value.length === 0) {
        return undefined;
    }

    const xs = chartData.value.map((d) => d.x);

    return [Math.min(...xs), Math.max(...xs)];
});

const presentValues = computed(() =>
    chartData.value.flatMap((d) =>
        [d.thisPeriod, d.prevPeriod].filter(
            (value): value is number => value !== null && Number.isFinite(value),
        ),
    ),
);

const maxValue = computed(() =>
    presentValues.value.length > 0 ? Math.max(...presentValues.value) : 0,
);

const minValue = computed(() =>
    presentValues.value.length > 0 ? Math.min(...presentValues.value) : 0,
);

const axisTicks = computed(() =>
    props.zeroBase
        ? buildAxisTicks(maxValue.value)
        : buildRangeAxisTicks(minValue.value, maxValue.value),
);

const yDomain = computed<[number, number]>(() => {
    if (!props.zeroBase && maxValue.value > minValue.value) {
        const top = axisTicks.value[0] ?? maxValue.value;
        const bottom = axisTicks.value.at(-1) ?? minValue.value;

        return [bottom, top];
    }

    return [0, axisTicks.value[0] ?? (maxValue.value || 1)];
});

const plotPadding = computed(() => ({
    top: 8,
    bottom: props.allXTicks ? 4 : 0,
    left: props.zeroBase ? 0 : 52,
    right: 8,
}));

const xTickValues = computed(() => {
    const labelledCategories =
        Boolean(props.labels?.length) &&
        chartData.value.length > 0 &&
        chartData.value.length <= 9;

    if (!props.allXTicks && !labelledCategories) {
        return undefined;
    }

    return chartData.value.map((d) => d.x);
});

const pointData = computed(() =>
    chartData.value.filter((d) => d.thisPeriod !== null),
);

const lastPointX = computed(() => pointData.value.at(-1)?.x);

const pointSize = (d: TrendDatum) => (d.x === lastPointX.value ? 6 : 4);
const pointColor = (d: TrendDatum) =>
    d.x === lastPointX.value
        ? PRIMARY_COLOR
        : 'var(--midfi-color-surface-white)';

const chartConfig = computed<ChartConfig>(() => {
    const config: ChartConfig = {
        thisPeriod: {
            label: props.primaryLabel,
            color: PRIMARY_COLOR,
        },
    };

    if (hasComparison.value) {
        config.prevPeriod = {
            label: props.comparisonLabel,
            color: COMPARISON_COLOR,
        };
    }

    return config;
});

const x = (d: TrendDatum) => d.x;
/** Unovis child `:data` is ignored when the XY container already has data — accessors must read chartData keys. */
const yThis = (d: TrendDatum) =>
    d.thisPeriod === null ? undefined : d.thisPeriod;
const yPrev = (d: TrendDatum) =>
    d.prevPeriod === null ? undefined : d.prevPeriod;

/** Where today's dotted segment starts: the primary point before today. */
const todayFromX = computed(() =>
    props.endsToday && pointData.value.length >= 2
        ? pointData.value.at(-2)!.x
        : undefined,
);
/** The primary series up to the point before today; all of it when it does not end today. */
const ySettled = (d: TrendDatum) =>
    todayFromX.value === undefined || d.x <= todayFromX.value
        ? yThis(d)
        : undefined;
const yToday = (d: TrendDatum) =>
    todayFromX.value !== undefined && d.x >= todayFromX.value
        ? yThis(d)
        : undefined;

const crosshairY = computed(() => {
    if (hasComparison.value) {
        return [yThis, yPrev];
    }

    return [yThis];
});

const crosshairColor = computed(() => {
    if (hasComparison.value) {
        return [PRIMARY_COLOR, COMPARISON_COLOR];
    }

    return [PRIMARY_COLOR];
});

const formatXTick = (tick: number | Date): string => {
    const n = typeof tick === 'number' ? tick : tick.valueOf();
    const datum = chartData.value.find((d) => d.x === n);

    if (datum?.label !== undefined) {
        return datum.label;
    }

    if (!Number.isInteger(n)) {
        return '';
    }

    const label = props.labels?.[n - 1];

    if (label !== undefined) {
        return label;
    }

    return String(n);
};

const formatYTick = (tick: number | Date): string => {
    const n = typeof tick === 'number' ? tick : tick.valueOf();

    return props.valueFormatter(n);
};

/** Midfi `.nc-tip` — dark, dense, snaps with the crosshair. */
function midfiTipHtml(datum: TrendDatum): string {
    const rows: MidfiNcTipRow[] = [];

    if (datum.thisPeriod !== null) {
        rows.push({
            key: props.primaryLabel,
            value: props.valueFormatter(datum.thisPeriod),
        });
    }

    if (
        props.deltaLabel !== undefined &&
        datum.thisPeriod !== null &&
        datum.prevPeriod !== null &&
        datum.prevPeriod !== 0
    ) {
        rows.push({
            key: props.deltaLabel,
            value: midfiDeltaChip(datum.thisPeriod, datum.prevPeriod),
            html: true,
        });
    } else if (datum.prevPeriod !== null) {
        rows.push({
            key: props.comparisonLabel,
            value: props.valueFormatter(datum.prevPeriod),
        });
    }

    const extra = props.tooltipExtraRows?.(datum.x - 1) ?? [];
    rows.push(...extra);

    return midfiNcTipHtml(datum.label, rows);
}

function isTrendDatum(value: unknown): value is TrendDatum {
    return (
        value !== null &&
        typeof value === 'object' &&
        'thisPeriod' in value
    );
}

const tooltipTemplate = midfiXyTooltipTemplate(
    (raw, xValue) =>
        resolveUnovisDatum(raw, xValue, chartData.value, isTrendDatum),
    midfiTipHtml,
    (datum) => datum.thisPeriod != null || datum.prevPeriod != null,
);

const legendItems = computed<TrendLegendItem[]>(() => {
    const items: TrendLegendItem[] = [
        { label: props.primaryLabel, swatch: 'solid' },
    ];

    if (todayFromX.value !== undefined && props.todayLabel !== undefined) {
        items.push({ label: props.todayLabel, swatch: 'today' });
    }

    if (hasComparison.value) {
        items.push({ label: props.comparisonLabel, swatch: 'prev' });
    }

    return items;
});
</script>

<template>
    <div
        v-if="chartData.length > 0"
        class="midfi-trend flex flex-col gap-2"
        :class="{ 'midfi-trend--snap': showPoints }"
    >
        <TrendLegend :items="legendItems" />

        <ChartContainer
            :config="chartConfig"
            cursor
            class="midfi-trendwrap aspect-auto w-full justify-end **:data-vis-xy-container:min-h-0"
        >
            <VisXYContainer
                :data="chartData"
                :x-domain="resolvedXDomain"
                :y-domain="yDomain"
                :padding="plotPadding"
            >
                <VisArea
                    v-if="!flat"
                    :x="x"
                    :y="ySettled"
                    :color="PRIMARY_COLOR"
                    :opacity="0.16"
                    :curve-type="CurveType.Linear"
                    :line="true"
                    :line-color="PRIMARY_COLOR"
                    :line-width="2"
                />
                <VisLine
                    v-else
                    :x="x"
                    :y="ySettled"
                    :color="PRIMARY_COLOR"
                    :line-width="2"
                    :curve-type="CurveType.Linear"
                />
                <VisLine
                    v-if="todayFromX !== undefined"
                    :x="x"
                    :y="yToday"
                    :color="PRIMARY_COLOR"
                    :line-width="2"
                    :line-dash-array="TODAY_DASH"
                    :curve-type="CurveType.Linear"
                />
                <VisLine
                    v-if="hasComparison"
                    :x="x"
                    :y="yPrev"
                    :color="COMPARISON_COLOR"
                    :line-width="1.5"
                    :line-dash-array="[5, 4]"
                    :curve-type="CurveType.Linear"
                />
                <VisScatter
                    v-if="showPoints"
                    :data="pointData"
                    :x="x"
                    :y="yThis"
                    :size="pointSize"
                    :color="pointColor"
                    :stroke-color="PRIMARY_COLOR"
                    :stroke-width="1.5"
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
                    :num-ticks="xTickValues ? undefined : 9"
                    :grid-line="false"
                    :tick-line="Boolean(allXTicks)"
                    :domain-line="true"
                />
                <ChartTooltip v-bind="MIDFI_XY_TOOLTIP" />
                <ChartCrosshair
                    v-bind="MIDFI_XY_CROSSHAIR"
                    :template="tooltipTemplate"
                    :x="x"
                    :color="crosshairColor"
                    :y="crosshairY"
                    :circle-radius="showPoints ? 4 : 3"
                />
            </VisXYContainer>
        </ChartContainer>
    </div>
</template>
