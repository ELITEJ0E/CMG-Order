<script setup lang="ts">
import type { SheetCell } from '@genie/ui/lib/page-export';
import { useExportSection } from '@genie/ui/lib/page-export';
import { numberCell, textCell } from '@genie/ui/lib/page-export';
import { useElementSize } from '@vueuse/core';
import { computed, ref, useTemplateRef } from 'vue';
import { __ } from '@/i18n';
import {
    pointLabel,
    pointName,
    pointTicks,
    valueAxis,
} from '@/lib/trend-chart';
import type { ChartPoint } from '@/lib/trend-chart';
import type { TrendInterval } from '@/types/generated/Shared';

export type TrendLine = {
    key: string;
    label: string;
    /** A CSS colour: var(--data-1). */
    color: string;
    /** One value per point; null where there is none (after today). */
    values: (number | null)[];
    /** The comparison, point N under point N, drawn as a faint grey dash (--st-prev). */
    previous?: (number | null)[];
    /** A value in the tooltip: RM 12,480. */
    format: (value: number) => string;
    /**
     * The right axis for a second unit, a hidden scale for a third; the
     * left when not given.
     */
    side?: Side;
    /** Plain rows under the line's in the tooltip, such as the amounts behind a rate. */
    details?: (index: number) => TrendDetail[];
};

/** A plain tooltip row; `figure` is the number it prints, for the Excel export. */
export type TrendDetail = {
    label: string;
    value: string;
    figure?: number | null;
};

export type Side = 'left' | 'right' | 'third';

/**
 * The Dashboard's trend chart, drawn as the hi-fi v0.1 prototype's
 * `.m1-chart`: solid gridlines, the labels in HTML (13px/600, --ink3), each
 * line solid with no area, its comparison a faint grey dash (hi-fi v1.2's
 * --st-prev, dashed 4 4, whatever the line's colour), and a
 * white tooltip with a rule and a dot. Every axis frames its values (hi-fi
 * v1.2), and a line still trading today is drawn like the rest. A second
 * unit takes a right axis, its labels in its line's colour at its own
 * values, with no grid lines of its own. A third unit has a scale of its
 * own with no axis or labels, as the prototype draws it; its values show in
 * the tooltip. The key names the first line, its
 * comparison, then the rest, each on the right axis marked so; the slot `aside` sits at its end, such as a
 * measure's Compare with boxes. The CDP keeps the shared
 * `TrendLineChart`.
 */
const props = withDefaults(
    defineProps<{
        /** The x axis: an hour, a day, a week, a month or a year each (`trendPoints`). */
        points: ChartPoint[];
        interval: TrendInterval;
        /** The point still in progress, by index: its tooltip says so far. */
        soFar?: number | null;
        lines: TrendLine[];
        /** A value axis label: RM 5.5M. */
        axisLabel: (value: number) => string;
        /** The right axis' labels, for the lines on it. */
        rightAxisLabel?: (value: number) => string;
        /** The key under the title; off when the figure tabs are the key. */
        legend?: boolean;
        /**
         * Where the key goes instead, such as a card's title row (a selector
         * for a Teleport, rendered in the same pass).
         */
        legendTo?: string;
        /** The legend and tooltip name of the comparison. */
        previousLabel?: string;
        /** What the chart shows, for a screen reader. */
        label: string;
        /** The tooltip's heading for a point, in place of its name. */
        describe?: (index: number) => string;
    }>(),
    {
        describe: undefined,
        soFar: null,
        rightAxisLabel: undefined,
        legend: true,
        legendTo: undefined,
        previousLabel: undefined,
    },
);

/** The plot's drawing box; it stretches to the chart, the strokes do not. */
const WIDTH = 1000;
const HEIGHT = 204;
/** The room each x label gets: the prototype's labels sit well apart. */
const X_LABEL_SPACE = 96;
const MIN_LABELS = 3;

const plot = useTemplateRef<SVGSVGElement>('plot');
const { width } = useElementSize(plot);

const count = computed(() => props.points.length);

const hasPrevious = computed(() =>
    props.lines.some((line) => line.previous?.some((value) => value !== null)),
);

function sideOf(line: TrendLine): Side {
    return line.side ?? 'left';
}

function valuesOn(side: Side): number[] {
    return props.lines
        .filter((line) => sideOf(line) === side)
        .flatMap((line) =>
            [...line.values, ...(line.previous ?? [])].filter(
                (value): value is number => value !== null,
            ),
        );
}

const axis = computed(() => valueAxis(valuesOn('left')));

/** A right-hand axis and its labels' colour, when a line is on it. */
function sideAxis(side: Side) {
    const first = props.lines.find((line) => sideOf(line) === side);

    return first
        ? {
              ...valueAxis(valuesOn(side)),
              color: first.color,
          }
        : null;
}

const rightAxis = computed(() => sideAxis('right'));
/** The third unit's scale: it places the lines, and draws no axis. */
const thirdAxis = computed(() => sideAxis('third'));

/** 0 at the first point, 1 at the last; the middle for a single point. */
function xFraction(index: number): number {
    return count.value > 1 ? index / (count.value - 1) : 0.5;
}

/** 0 at the axis' bottom, 1 at its top. */
function yFraction(value: number, side: Side): number {
    const { min, max } =
        (side === 'right' && rightAxis.value) ||
        (side === 'third' && thirdAxis.value) ||
        axis.value;

    return max > min ? (value - min) / (max - min) : 0;
}

function yOf(value: number, side: Side = 'left'): number {
    return HEIGHT * (1 - yFraction(value, side));
}

/** A path through the values, broken where one is missing. */
function pathOf(values: readonly (number | null)[], side: Side): string {
    let d = '';
    let pen = false;

    values.forEach((value, index) => {
        if (value === null) {
            pen = false;

            return;
        }

        d += `${pen ? 'L' : 'M'}${(xFraction(index) * WIDTH).toFixed(2)} ${yOf(value, side).toFixed(2)}`;
        pen = true;
    });

    return d;
}

const drawn = computed(() =>
    props.lines.map((line) => ({
        line,
        path: pathOf(line.values, sideOf(line)),
        previous: line.previous ? pathOf(line.previous, sideOf(line)) : '',
    })),
);

const xTicks = computed(() =>
    pointTicks(
        props.points,
        props.interval,
        // Three at least, as the prototype keeps on a phone.
        Math.max(MIN_LABELS, width.value / X_LABEL_SPACE),
    ),
);

/** A spot on the plot, as a CSS length across the chart. */
function across(fraction: number): string {
    return `calc(var(--trend-left) + (100% - var(--trend-left) - var(--trend-right)) * ${fraction})`;
}

/** A value's height in the chart, in the plot's CSS height (--trend-plot-h). */
function down(value: number, side: Side = 'left'): string {
    return `calc(var(--trend-top) + var(--trend-plot-h) * ${yOf(value, side) / HEIGHT})`;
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

    frame.value = {
        plotLeft: box.left - chart.left,
        plotWidth: box.width,
        chartWidth: chart.width,
    };

    const fraction = Math.min(
        1,
        Math.max(0, (event.clientX - box.left) / box.width),
    );

    hovered.value =
        count.value > 1 ? Math.round(fraction * (count.value - 1)) : 0;
}

type TipRow = {
    key: string;
    label: string;
    /** No key for a detail row. */
    color: string | null;
    value: string;
    previous: boolean;
};

/** A point's name in its tooltip: the point, or so far while it trades. */
function headOf(index: number): string {
    const name = props.describe?.(index) ?? pointName(props.points[index]);

    return index === props.soFar
        ? __(':point (so far)', { point: name })
        : name;
}

function previousLabelOf(line: TrendLine): string {
    return props.lines.length > 1
        ? `${line.label}, ${props.previousLabel ?? ''}`
        : (props.previousLabel ?? '');
}

const tip = computed(() => {
    const index = hovered.value;

    if (index === null) {
        return null;
    }

    const rows: TipRow[] = [];
    const dots: { key: string; color: string; value: number; side: Side }[] =
        [];

    for (const line of props.lines) {
        const value = line.values[index] ?? null;

        if (value !== null) {
            rows.push({
                key: line.key,
                label: line.label,
                color: line.color,
                value: line.format(value),
                previous: false,
            });
            dots.push({
                key: line.key,
                color: line.color,
                value,
                side: sideOf(line),
            });
            line.details?.(index).forEach((detail, n) =>
                rows.push({
                    key: `${line.key}:detail:${n}`,
                    ...detail,
                    color: null,
                    previous: false,
                }),
            );
        }
    }

    for (const line of props.lines) {
        const value = line.previous?.[index] ?? null;

        if (value !== null) {
            rows.push({
                key: `${line.key}:previous`,
                label: previousLabelOf(line),
                color: 'var(--st-prev)',
                value: line.format(value),
                previous: true,
            });
        }
    }

    if (rows.length === 0) {
        return null;
    }

    const fraction = xFraction(index);

    return {
        head: headOf(index),
        rows,
        dots,
        left: across(fraction),
        tipLeft: `${tipLeft(fraction)}px`,
    };
});

function figureCell(line: TrendLine, value: number | null | undefined) {
    return value === null || value === undefined
        ? textCell(null)
        : numberCell(value, line.format(value));
}

/**
 * The chart in the Excel export: a row a point, as its tooltip reads (its
 * name, each line with its plain rows, then the comparisons), every point
 * drawn, a point with nothing yet left empty.
 */
useExportSection(() => {
    if (count.value === 0 || props.lines.length === 0) {
        return null;
    }

    const indexes = props.points.map((_, index) => index);
    /** Each line's plain rows, named as on the first point that has them. */
    const details = props.lines.map(
        (line) =>
            indexes
                .map((index) => line.details?.(index) ?? [])
                .find((rows) => rows.length > 0) ?? [],
    );
    const compared = props.lines.filter((line) =>
        line.previous?.some((value) => value !== null),
    );

    return {
        title: __('Points'),
        columns: [
            __('Point'),
            ...props.lines.flatMap((line, n) => [
                line.label,
                ...details[n].map((detail) => detail.label),
            ]),
            ...compared.map(previousLabelOf),
        ],
        rows: indexes.map((index): SheetCell[] => [
            textCell(headOf(index)),
            ...props.lines.flatMap((line, n) => {
                const value = line.values[index] ?? null;
                const rows =
                    value === null ? [] : (line.details?.(index) ?? []);

                return [
                    figureCell(line, value),
                    ...details[n].map((_, d) => {
                        const detail = rows[d];

                        return detail
                            ? numberCell(detail.figure, detail.value)
                            : textCell(null);
                    }),
                ];
            }),
            ...compared.map((line) => figureCell(line, line.previous?.[index])),
        ]),
    };
});

/**
 * The tooltip beside the rule: to its right when it fits, else to its left,
 * else (a phone) centred on it and kept inside the chart.
 */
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

/** A line's name in the key, which says when it is read on the right axis. */
function keyLabel(line: TrendLine): string {
    return sideOf(line) === 'right'
        ? __(':measure (right scale)', { measure: line.label })
        : line.label;
}

/** A point alone has no line to draw: a dot shows it. */
const single = computed(() => count.value === 1);
</script>

<template>
    <div class="trend">
        <div
            v-if="legend || $slots.aside"
            v-show="!legendTo || $slots.aside"
            class="trend-head"
        >
            <Teleport :to="legendTo" :disabled="!legendTo" defer>
                <div v-if="legend" class="trend-legend">
                    <template v-for="(line, index) in lines" :key="line.key">
                        <span>
                            <i
                                class="trend-key"
                                :style="{ background: line.color }"
                            />
                            {{ keyLabel(line) }}
                        </span>
                        <span
                            v-if="index === 0 && hasPrevious && previousLabel"
                        >
                            <i class="trend-key trend-key--prev" />
                            {{ previousLabel }}
                        </span>
                    </template>
                </div>
            </Teleport>
            <slot name="aside" />
        </div>

        <div
            class="trend-chart"
            @pointermove="onPointerMove"
            @pointerleave="hovered = null"
        >
            <svg
                ref="plot"
                class="trend-plot"
                :viewBox="`0 0 ${WIDTH} ${HEIGHT}`"
                preserveAspectRatio="none"
                role="img"
                :aria-label="label"
            >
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
                    <path
                        v-if="path.previous"
                        class="trend-prev"
                        :d="path.previous"
                        vector-effect="non-scaling-stroke"
                    />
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

            <span
                v-for="tick in axis.ticks"
                :key="tick"
                class="trend-ylab"
                :style="{ top: down(tick) }"
            >
                {{ axisLabel(tick) }}
            </span>
            <template v-if="rightAxis && rightAxisLabel">
                <span
                    v-for="tick in rightAxis.ticks"
                    :key="`right:${tick}`"
                    class="trend-ylab trend-ylab--right"
                    :style="{
                        top: down(tick, 'right'),
                        color: rightAxis.color,
                    }"
                >
                    {{ rightAxisLabel(tick) }}
                </span>
            </template>
            <span
                v-for="index in xTicks"
                :key="index"
                class="trend-xlab"
                :style="{ left: across(xFraction(index)) }"
            >
                {{ pointLabel(points[index], interval) }}
            </span>

            <template v-if="single">
                <template v-for="line in lines" :key="line.key">
                    <span
                        v-if="line.previous && line.previous[0] != null"
                        class="trend-dot trend-dot--prev"
                        :style="{
                            left: across(0.5),
                            top: down(line.previous[0], sideOf(line)),
                        }"
                    />
                    <span
                        v-if="line.values[0] !== null"
                        class="trend-dot"
                        :style="{
                            left: across(0.5),
                            top: down(line.values[0]!, sideOf(line)),
                            background: line.color,
                        }"
                    />
                </template>
            </template>

            <div v-if="tip" class="trend-hover" aria-hidden="true">
                <span class="trend-rule" :style="{ left: tip.left }" />
                <span
                    v-for="dot in tip.dots"
                    :key="dot.key"
                    class="trend-dot"
                    :style="{
                        left: tip.left,
                        top: down(dot.value, dot.side),
                        background: dot.color,
                    }"
                />
                <div
                    ref="tipBox"
                    class="trend-tip"
                    :style="{ left: tip.tipLeft }"
                >
                    <div class="trend-tip-h">{{ tip.head }}</div>
                    <div
                        v-for="row in tip.rows"
                        :key="row.key"
                        class="trend-tip-r"
                        :class="{ 'is-prev': row.previous }"
                    >
                        <i
                            :style="{
                                background: row.color ?? 'transparent',
                            }"
                        />
                        {{ row.label }}
                        <b>{{ row.value }}</b>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
