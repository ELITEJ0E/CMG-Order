<script setup lang="ts">
import { useExportSection } from '@genie/ui/lib/page-export';
import { useElementSize } from '@vueuse/core';
import { computed, ref, useTemplateRef } from 'vue';
import { figureCell, textCell } from '@/exportCells';
import { __ } from '@/i18n';

/** A bubble: its place on both measures, its size, and its pick colour when picked. */
export type MapPoint = {
    id: number | string;
    name: string;
    x: number;
    y: number;
    size: number;
    /** The pick's compare colour; none draws it grey. */
    color: string | null;
    /** Its figures in the tip: label and value. */
    rows: [string, string][];
};

/**
 * One measure against another, one bubble a record, on doubling scales both ways, so a few far-out records do not
 * squeeze the rest into a corner: Segment Performance's Visits a Month against Average Order (CDP hi-fi v1.0
 * `segments.html`, each Segment sized by its Members, a click picks it to compare), and Voucher Performance's Discount
 * and Sales (`voucher-performance.html`, a click opens the Voucher, one dashed line at a ratio of y to x). The picked
 * ones take their compare colour, the rest grey. Hovering or focusing a bubble draws its crosshair and its tip (the
 * design system's plot tip, as Menu Engineering's). Drawn in HTML on the design system's plot (`.menu-eng`), sized to
 * the card. In the page's Excel export: a row a bubble, its name and the figures its tip gives.
 */
const props = defineProps<{
    points: MapPoint[];
    xLabel: string;
    yLabel: string;
    /** The plot's name for a screen reader: "Average Order against Visits a Month, one bubble per Segment". */
    ariaLabel?: string;
    /** A click opens the bubble's record rather than picking it: no pressed state. */
    opens?: boolean;
    /**
     * A dashed line where y is this many times x (on doubling scales both ways it is straight), named in `ratioLabel`:
     * Discount and Sales' all-vouchers Voucher ROI, where sales are (ROI + 1) times the discount. The y scale stretches
     * so the line always crosses the plot, at the middle of the bubbles' x; its key shows even when there is no line
     * to draw (a ratio of nothing or less).
     */
    ratio?: number | null;
    ratioLabel?: string;
    /** The bubbles' colours named, before the ratio's line: Cost and Sales' Campaigns and Automations. */
    keys?: { label: string; color: string }[];
    /** Every bubble this wide, in pixels, when they are not sized. */
    diameter?: number;
    /** Tick labels, e.g. "2" and "RM 40". */
    xTick: (value: number) => string;
    yTick: (value: number) => string;
    /** Each scale doubles from this, so the ticks are round: 1 for visits, 10 (RM) for money. */
    xBase: number;
    yBase: number;
    /** What a bubble is, the export's first column: "Segment". */
    noun?: string;
}>();

const emit = defineEmits<{ toggle: [id: number | string] }>();

const HEIGHT = 325;
const MIN_BUBBLE = 8;
const MAX_BUBBLE = 32;

const plot = useTemplateRef<HTMLElement>('plot');
const map = useTemplateRef<HTMLElement>('map');
const { width } = useElementSize(plot);

/** Every doubling of `base` from at or below the smallest value to at or above the largest. */
function ticks(values: number[], base: number): number[] {
    const positive = values.filter((value) => value > 0);

    if (positive.length === 0) {
        return [base, base * 2];
    }

    let low = Math.floor(Math.log2(Math.min(...positive) / base));
    let high = Math.ceil(Math.log2(Math.max(...positive) / base));

    if (high <= low) {
        low -= 1;
        high += 1;
    }

    return Array.from({ length: high - low + 1 }, (_, index) => base * 2 ** (low + index));
}

/** Where the ratio's line is at the middle of the bubbles' x (on a doubling scale, the geometric middle); null without a line. */
const ratioAtMiddle = computed(() => {
    const xs = props.points.map((point) => point.x).filter((x) => x > 0);

    if (!props.ratio || props.ratio <= 0 || xs.length === 0) {
        return null;
    }

    return props.ratio * Math.sqrt(Math.min(...xs) * Math.max(...xs));
});

const xTicks = computed(() => ticks(props.points.map((point) => point.x), props.xBase));
const yTicks = computed(() =>
    ticks([...props.points.map((point) => point.y), ...(ratioAtMiddle.value === null ? [] : [ratioAtMiddle.value])], props.yBase),
);

/** Where a value sits along a doubling scale, 0 to 1. */
function along(value: number, scale: number[]): number {
    const low = Math.log2(scale[0]);
    const high = Math.log2(scale[scale.length - 1]);

    return (Math.log2(Math.max(value, scale[0])) - low) / (high - low);
}

useExportSection(
    () =>
        props.points.length === 0
            ? null
            : {
                  columns: [props.noun ?? __('Name'), ...props.points[0].rows.map(([label]) => label)],
                  rows: props.points.map((point) => [textCell(point.name), ...point.rows.map(([, value]) => figureCell(value))]),
              },
    // Two roots, the key and the plot: the section is the plot's.
    () => map.value,
);

const largest = computed(() => Math.max(1, ...props.points.map((point) => point.size)));

/** The bubbles, the picked ones last so they draw on top, each with its place in percent and its diameter. */
const bubbles = computed(() =>
    [...props.points]
        .sort((a, b) => Number(a.color !== null) - Number(b.color !== null))
        .map((point) => ({
            ...point,
            left: along(point.x, xTicks.value) * 100,
            bottom: along(point.y, yTicks.value) * 100,
            diameter: props.diameter ?? MIN_BUBBLE + Math.sqrt(point.size / largest.value) * (MAX_BUBBLE - MIN_BUBBLE),
        })),
);

/** Show fewer x ticks when the plot is narrow, every other one, so their labels never meet. */
const xShown = computed(() => (width.value > 0 && width.value / xTicks.value.length < 48 ? xTicks.value.filter((_, index) => index % 2 === 0) : xTicks.value));

/** The ratio's line from where it enters the plot to where it leaves it, in percent of the plot; null when it misses it. */
const ratioLine = computed(() => {
    if (!props.ratio || props.ratio <= 0) {
        return null;
    }

    const [xLow, xHigh] = [xTicks.value[0], xTicks.value[xTicks.value.length - 1]];
    const [yLow, yHigh] = [yTicks.value[0], yTicks.value[yTicks.value.length - 1]];
    const from = Math.max(xLow, yLow / props.ratio);
    const to = Math.min(xHigh, yHigh / props.ratio);

    if (from >= to) {
        return null;
    }

    return {
        x1: along(from, xTicks.value) * 100,
        y1: 100 - along(from * props.ratio, yTicks.value) * 100,
        x2: along(to, xTicks.value) * 100,
        y2: 100 - along(to * props.ratio, yTicks.value) * 100,
    };
});

const hovered = ref<number | string | null>(null);
const tip = computed(() => bubbles.value.find((bubble) => bubble.id === hovered.value) ?? null);

/** The tip opens over its bubble, held inside the plot at either edge. */
const tipSide = computed(() => (tip.value === null ? '' : tip.value.left < 20 ? 'is-start' : tip.value.left > 80 ? 'is-end' : ''));
</script>

<template>
    <p v-if="ratioLabel || keys?.length" class="value-map-key" data-test="value-map-key">
        <span v-for="key in keys" :key="key.label"><i class="is-dot" :style="{ background: key.color }" aria-hidden="true" />{{ key.label }}</span>
        <span v-if="ratioLabel"><i aria-hidden="true" />{{ ratioLabel }}</span>
    </p>
    <div ref="map" class="value-map" :style="{ '--map-h': `${HEIGHT}px` }" data-test="value-map">
        <span class="value-map-y" aria-hidden="true">{{ yLabel }}</span>
        <div class="value-map-frame">
            <div class="value-map-yticks" aria-hidden="true">
                <span v-for="value in yTicks" :key="value" :style="{ bottom: `${along(value, yTicks) * 100}%` }">{{ yTick(value) }}</span>
            </div>
            <div ref="plot" class="value-map-plot" role="group" :aria-label="ariaLabel ?? __(':y against :x, one bubble per Segment, sized by Members', { x: xLabel, y: yLabel })">
                <i v-for="value in yTicks" :key="`y${value}`" class="value-map-grid is-y" :style="{ bottom: `${along(value, yTicks) * 100}%` }" aria-hidden="true" />
                <i v-for="value in xTicks" :key="`x${value}`" class="value-map-grid is-x" :style="{ left: `${along(value, xTicks) * 100}%` }" aria-hidden="true" />

                <svg v-if="ratioLine" class="value-map-ratio" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true" data-test="value-map-ratio">
                    <line :x1="ratioLine.x1" :y1="ratioLine.y1" :x2="ratioLine.x2" :y2="ratioLine.y2" />
                </svg>

                <template v-if="tip">
                    <i class="value-map-cross is-x" :style="{ left: `${tip.left}%`, height: `${tip.bottom}%` }" aria-hidden="true" />
                    <i class="value-map-cross is-y" :style="{ bottom: `${tip.bottom}%`, width: `${tip.left}%` }" aria-hidden="true" />
                </template>

                <button
                    v-for="bubble in bubbles"
                    :key="bubble.id"
                    type="button"
                    class="value-map-dot"
                    :class="{ 'is-on': bubble.color !== null }"
                    :style="{ left: `${bubble.left}%`, bottom: `${bubble.bottom}%`, width: `${bubble.diameter}px`, height: `${bubble.diameter}px`, background: bubble.color ?? undefined }"
                    :aria-pressed="opens ? undefined : bubble.color !== null"
                    :aria-label="`${bubble.name}: ${bubble.rows.map(([label, value]) => `${label} ${value}`).join(', ')}`"
                    :data-test="`map-${bubble.id}`"
                    @mouseenter="hovered = bubble.id"
                    @mouseleave="hovered = null"
                    @focus="hovered = bubble.id"
                    @blur="hovered = null"
                    @click="emit('toggle', bubble.id)"
                />

                <div v-if="tip" class="value-map-tip" :class="tipSide" :style="{ left: `${tip.left}%`, bottom: `calc(${tip.bottom}% + ${tip.diameter / 2}px)` }" aria-hidden="true">
                    <b>{{ tip.name }}</b>
                    <span v-for="[label, value] in tip.rows" :key="label">{{ label }}: {{ value }}</span>
                </div>
            </div>
            <div class="value-map-xticks" aria-hidden="true">
                <span v-for="value in xShown" :key="value" :style="{ left: `${along(value, xTicks) * 100}%` }">{{ xTick(value) }}</span>
            </div>
        </div>
        <span class="value-map-x" aria-hidden="true">{{ xLabel }}</span>
    </div>
</template>
