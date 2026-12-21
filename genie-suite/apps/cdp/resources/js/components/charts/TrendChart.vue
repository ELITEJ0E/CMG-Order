<script setup lang="ts">
import { numberCell, textCell, useExportSection } from '@genie/ui/lib/page-export';
import type { SheetCell } from '@genie/ui/lib/page-export';
import { useElementSize } from '@vueuse/core';
import { computed, ref, useTemplateRef } from 'vue';
import { __ } from '@/i18n';
import { DAY_STEPS, pointTicks, valueAxis } from '@/trend';
import type { ChartPoint } from '@/trend';

/** Where a line is read: the left axis, the right, or a scale of its own with no axis. */
type Side = 'left' | 'right' | 'own';

export type TrendLine = {
    key: string;
    label: string;
    /** A CSS colour: var(--series-1). */
    color: string;
    /** One value per point; null where there is none. */
    values: (number | null)[];
    /** The comparison, point N under point N, drawn as a faint grey dash (--st-prev). */
    previous?: (number | null)[];
    /** A value in the tooltip: RM 12,480.00. */
    format: (value: number) => string;
    /**
     * Its unit's scale ('count', 'money'): lines that share one share a scale. The first line's is the left axis, the
     * next unit's the right axis, and each unit after that a scale of its own. None: the left axis.
     */
    scale?: string;
    /** The right axis's labels, when this line is the first on it. */
    axis?: (value: number) => string;
};

/**
 * The design system's trend chart (the Dashboard's `TrendChart.vue`, copied; hi-fi v0.1
 * `.m1-chart`): solid gridlines, the labels in HTML (--chart-axis-*), each line solid with no area from the plot's
 * left edge to its right, its comparison a faint grey dash (--st-prev, dashed 4 4, whatever the line's colour), and a
 * white tooltip with a rule and a dot. Every axis frames its values (hi-fi v1.2), leaving off a label that would
 * repeat the one under it, and a point still in progress is drawn like the rest, its tooltip saying so far. The lines
 * are placed by their units (`scale`), in the order given: the first unit on the left axis, a second on a right axis,
 * its labels in its line's colour (in ink where several lines share it), with no grid lines of its own; every further
 * unit has a scale of its own with no axis, its values in the tooltip (prototype v1.1 `shell.js` `m.own`). The key
 * names the first line, its comparison, then the rest, each off the left axis marked "(right scale)" or "(own scale)";
 * it can sit in the card's title row instead (`legendTo`). In the page's Excel export it gives its points, a row each.
 */
const props = withDefaults(
    defineProps<{
        /** The x axis: a day or a month each. */
        points: ChartPoint[];
        /** The label steps tried, smallest first (DAY_STEPS, MONTH_STEPS). */
        labelSteps?: readonly number[];
        /** The point still in progress, by index: its tooltip says so far. */
        soFar?: number | null;
        lines: TrendLine[];
        /** A value axis label: 10K. */
        axisLabel: (value: number) => string;
        /** The key over the chart; off when the tiles are the key. */
        legend?: boolean;
        /** Where the key goes instead, such as a card's title row (a selector for a Teleport, rendered in the same pass). */
        legendTo?: string;
        /** The legend and tooltip name of the comparison. */
        previousLabel?: string;
        /** What the chart shows, for a screen reader. */
        label: string;
        /** Every axis keeps 0 at its foot, however far above it the lines run (prototype v1.1 `zero:true`). */
        zero?: boolean;
    }>(),
    {
        labelSteps: () => DAY_STEPS,
        soFar: null,
        legend: true,
        legendTo: undefined,
        previousLabel: undefined,
        zero: false,
    },
);

defineSlots<{
    /** Beside the key, at the right of its row: a measure page's Compare with. */
    aside?: () => unknown;
}>();

/** The plot's drawing box; it stretches to the chart, the strokes do not. */
const WIDTH = 1000;
const HEIGHT = 204;
/** The room each x label gets: the prototype's labels sit well apart. */
const X_LABEL_SPACE = 96;
const MIN_LABELS = 3;

const plot = useTemplateRef<SVGSVGElement>('plot');
const { width } = useElementSize(plot);

const count = computed(() => props.points.length);

const hasPrevious = computed(() => props.lines.some((line) => line.previous?.some((value) => value !== null)));

/** A line's scale; a line with none is read on the first line's, the left axis. */
function scaleOf(line: TrendLine): string {
    return line.scale ?? props.lines[0]?.scale ?? '';
}

/** The units in the order their first line comes: the left axis's, the right's, then those on scales of their own. */
const scales = computed(() => [...new Set(props.lines.map(scaleOf))]);

function sideOf(line: TrendLine): Side {
    const place = scales.value.indexOf(scaleOf(line));

    return place <= 0 ? 'left' : place === 1 ? 'right' : 'own';
}

/** Each scale's axis, over every value its lines draw. */
const axes = computed(
    () =>
        new Map(
            scales.value.map((scale) => [
                scale,
                valueAxis([
                    ...props.lines
                        .filter((line) => scaleOf(line) === scale)
                        .flatMap((line) => [...line.values, ...(line.previous ?? [])].filter((value): value is number => value !== null)),
                    ...(props.zero ? [0] : []),
                ]),
            ]),
        ),
);

const axis = computed(() => axes.value.get(scales.value[0] ?? '') ?? valueAxis([]));

/** The right axis, its labels and their colour: its line's, or ink where several lines share it. */
const rightAxis = computed(() => {
    const scale = scales.value[1];
    const on = props.lines.filter((line) => scale !== undefined && scaleOf(line) === scale);
    const ticks = scale === undefined ? undefined : axes.value.get(scale);

    return ticks && on.length > 0 ? { ...ticks, format: on[0].axis, color: on.length === 1 ? on[0].color : undefined } : null;
});

/** An axis' labels, bottom to top; one that reads as the one under it is left off, its gridline kept. */
function labelsOf(ticks: readonly number[], format: (value: number) => string): { tick: number; text: string }[] {
    return ticks
        .map((tick) => ({ tick, text: format(tick) }))
        .filter((label, i, all) => label.text !== '' && (i === 0 || label.text !== all[i - 1].text));
}

const leftLabels = computed(() => labelsOf(axis.value.ticks, props.axisLabel));
const rightLabels = computed(() => (rightAxis.value?.format ? labelsOf(rightAxis.value.ticks, rightAxis.value.format) : []));

/** 0 at the first point, 1 at the last; the middle for a single point. */
function xFraction(index: number): number {
    return count.value > 1 ? index / (count.value - 1) : 0.5;
}

/** 0 at the scale's bottom, 1 at its top; the left axis's when no scale is given. */
function yFraction(value: number, scale?: string): number {
    const { min, max } = (scale !== undefined && axes.value.get(scale)) || axis.value;

    return max > min ? (value - min) / (max - min) : 0;
}

function yOf(value: number, scale?: string): number {
    return HEIGHT * (1 - yFraction(value, scale));
}

/** A path through the values, broken where one is missing. */
function pathOf(values: readonly (number | null)[], scale: string): string {
    let d = '';
    let pen = false;

    values.forEach((value, index) => {
        if (value === null) {
            pen = false;

            return;
        }

        d += `${pen ? 'L' : 'M'}${(xFraction(index) * WIDTH).toFixed(2)} ${yOf(value, scale).toFixed(2)}`;
        pen = true;
    });

    return d;
}

const drawn = computed(() =>
    props.lines.map((line) => ({
        line,
        path: pathOf(line.values, scaleOf(line)),
        previous: line.previous ? pathOf(line.previous, scaleOf(line)) : '',
    })),
);

// Three labels at least, as the prototype keeps on a phone.
const xTicks = computed(() => pointTicks(count.value, props.labelSteps, Math.max(MIN_LABELS, width.value / X_LABEL_SPACE)));

/** A spot on the plot, as a CSS length across the chart. */
function across(fraction: number): string {
    return `calc(var(--trend-left) + (100% - var(--trend-left) - var(--trend-right)) * ${fraction})`;
}

/** A value's height in the chart, in the plot's CSS height (--trend-plot-h). */
function down(value: number, scale?: string): string {
    return `calc(var(--trend-top) + var(--trend-plot-h) * ${yOf(value, scale) / HEIGHT})`;
}

const hovered = ref<number | null>(null);
/** Where the plot sits in the chart, in px, as of the last move. */
const frame = ref({ plotLeft: 0, plotWidth: 0, chartWidth: 0 });
const tipBox = useTemplateRef<HTMLElement>('tipBox');
const { width: tipWidth } = useElementSize(tipBox);
/** The tooltip's distance from the rule. */
const TIP_GAP = 12;

function onPointerMove(event: PointerEvent) {
    const box = plot.value?.getBoundingClientRect();
    const chart = (event.currentTarget as HTMLElement).getBoundingClientRect();

    if (!box || box.width === 0 || count.value === 0) {
        return;
    }

    frame.value = { plotLeft: box.left - chart.left, plotWidth: box.width, chartWidth: chart.width };

    const fraction = Math.min(1, Math.max(0, (event.clientX - box.left) / box.width));

    hovered.value = count.value > 1 ? Math.round(fraction * (count.value - 1)) : 0;
}

type TipRow = { key: string; label: string; color: string; value: string; previous: boolean };

/** A point's name in its tooltip: the point, or so far while it is in progress. */
function headOf(index: number): string {
    const name = props.points[index]?.name ?? '';

    return index === props.soFar ? __(':point (so far)', { point: name }) : name;
}

function previousLabelOf(line: TrendLine): string {
    return props.lines.length > 1 ? `${line.label}, ${props.previousLabel ?? ''}` : (props.previousLabel ?? '');
}

function exportCell(line: TrendLine, value: number | null | undefined): SheetCell {
    return value === null || value === undefined ? textCell(null) : numberCell(value, line.format(value));
}

/**
 * The chart in the Excel export: a row a point, as its tooltip reads (its name, each line, then the comparisons), every
 * point drawn, a point with nothing left empty.
 */
useExportSection(() => {
    if (props.points.length === 0 || props.lines.length === 0) {
        return null;
    }

    const compared = props.lines.filter((line) => line.previous?.some((value) => value !== null));

    return {
        title: __('Points'),
        columns: [__('Point'), ...props.lines.map((line) => line.label), ...compared.map(previousLabelOf)],
        rows: props.points.map((_, index): SheetCell[] => [
            textCell(headOf(index)),
            ...props.lines.map((line) => exportCell(line, line.values[index])),
            ...compared.map((line) => exportCell(line, line.previous?.[index])),
        ]),
    };
});

const tip = computed(() => {
    const index = hovered.value;

    if (index === null) {
        return null;
    }

    const rows: TipRow[] = [];
    const dots: { key: string; color: string; value: number; scale: string }[] = [];

    for (const line of props.lines) {
        const value = line.values[index] ?? null;

        if (value !== null) {
            rows.push({ key: line.key, label: line.label, color: line.color, value: line.format(value), previous: false });
            dots.push({ key: line.key, color: line.color, value, scale: scaleOf(line) });
        }
    }

    for (const line of props.lines) {
        const value = line.previous?.[index] ?? null;

        if (value !== null) {
            rows.push({ key: `${line.key}:previous`, label: previousLabelOf(line), color: 'var(--st-prev)', value: line.format(value), previous: true });
        }
    }

    if (rows.length === 0) {
        return null;
    }

    const fraction = xFraction(index);

    return { head: headOf(index), rows, dots, left: across(fraction), tipLeft: `${tipLeft(fraction)}px` };
});

/** The tooltip beside the rule: to its right when it fits, else to its left, else (a phone) centred on it and kept inside the chart. */
function tipLeft(fraction: number): number {
    const { plotLeft, plotWidth, chartWidth } = frame.value;
    const x = plotLeft + fraction * plotWidth;
    const width = tipWidth.value;

    if (x + TIP_GAP + width <= chartWidth) {
        return x + TIP_GAP;
    }

    if (x - TIP_GAP - width >= 0) {
        return x - TIP_GAP - width;
    }

    return Math.max(0, Math.min(chartWidth - width, x - width / 2));
}

/** A line's name in the key, which says when it is not read on the left axis. */
function keyLabel(line: TrendLine): string {
    switch (sideOf(line)) {
        case 'right':
            return __(':measure (right scale)', { measure: line.label });
        case 'own':
            return __(':measure (own scale)', { measure: line.label });
        default:
            return line.label;
    }
}

/**
 * The points with no neighbour on their line (a chart of one point, or a rate with gaps either side): no segment draws
 * them, so a dot does, the comparison's in its grey.
 */
function lonePoints(values: readonly (number | null)[] | undefined): { index: number; value: number }[] {
    return (values ?? []).flatMap((value, index, all) =>
        value !== null && (all[index - 1] ?? null) === null && (all[index + 1] ?? null) === null ? [{ index, value }] : [],
    );
}

const lone = computed(() =>
    props.lines.flatMap((line) => [
        ...lonePoints(line.previous).map(({ index, value }) => ({ key: `${line.key}:previous:${index}`, index, value, scale: scaleOf(line), color: null })),
        ...lonePoints(line.values).map(({ index, value }) => ({ key: `${line.key}:${index}`, index, value, scale: scaleOf(line), color: line.color })),
    ]),
);
</script>

<template>
    <div class="trend">
        <div v-if="legend || $slots.aside" v-show="!legendTo || $slots.aside" class="trend-head">
            <Teleport v-if="legend" :to="legendTo" :disabled="!legendTo" defer>
                <div class="trend-legend" data-test="trend-legend">
                    <template v-for="(line, index) in lines" :key="line.key">
                        <span>
                            <i class="trend-key" :style="{ background: line.color }" />
                            {{ keyLabel(line) }}
                        </span>
                        <span v-if="index === 0 && hasPrevious && previousLabel">
                            <i class="trend-key trend-key--prev" />
                            {{ previousLabel }}
                        </span>
                    </template>
                </div>
            </Teleport>
            <slot name="aside" />
        </div>

        <div class="trend-chart" data-test="trend-chart" @pointermove="onPointerMove" @pointerleave="hovered = null">
            <svg ref="plot" class="trend-plot" :viewBox="`0 0 ${WIDTH} ${HEIGHT}`" preserveAspectRatio="none" role="img" :aria-label="label">
                <line
                    v-for="(tick, i) in axis.ticks"
                    :key="tick"
                    :class="i === 0 ? 'trend-axisline' : 'trend-grid'"
                    x1="0"
                    :x2="WIDTH"
                    :y1="yOf(tick)"
                    :y2="yOf(tick)"
                    vector-effect="non-scaling-stroke"
                />
                <template v-for="path in drawn" :key="path.line.key">
                    <path v-if="path.previous" class="trend-prev" :d="path.previous" vector-effect="non-scaling-stroke" />
                </template>
                <path
                    v-for="path in drawn"
                    :key="path.line.key"
                    class="trend-line"
                    :d="path.path"
                    :stroke="path.line.color"
                    vector-effect="non-scaling-stroke"
                />
            </svg>

            <span v-for="label in leftLabels" :key="label.tick" class="trend-ylab" :style="{ top: down(label.tick) }">
                {{ label.text }}
            </span>
            <span
                v-for="label in rightLabels"
                :key="`right:${label.tick}`"
                class="trend-ylab trend-ylab--right"
                :style="{ top: down(label.tick, scales[1]), color: rightAxis?.color }"
            >
                {{ label.text }}
            </span>
            <span v-for="index in xTicks" :key="index" class="trend-xlab" :style="{ left: across(xFraction(index)) }">
                {{ points[index].label }}
            </span>

            <span
                v-for="dot in lone"
                :key="dot.key"
                class="trend-dot"
                :class="{ 'trend-dot--prev': dot.color === null }"
                :style="{ left: across(xFraction(dot.index)), top: down(dot.value, dot.scale), background: dot.color ?? undefined }"
                data-test="trend-lone"
            />

            <div v-if="tip" class="trend-hover" aria-hidden="true">
                <span class="trend-rule" :style="{ left: tip.left }" />
                <span
                    v-for="dot in tip.dots"
                    :key="dot.key"
                    class="trend-dot"
                    :style="{ left: tip.left, top: down(dot.value, dot.scale), background: dot.color }"
                />
                <div ref="tipBox" class="trend-tip" :style="{ left: tip.tipLeft }">
                    <div class="trend-tip-h">{{ tip.head }}</div>
                    <div v-for="row in tip.rows" :key="row.key" class="trend-tip-r" :class="{ 'is-prev': row.previous }">
                        <i :style="{ background: row.color }" />
                        {{ row.label }}
                        <b>{{ row.value }}</b>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
