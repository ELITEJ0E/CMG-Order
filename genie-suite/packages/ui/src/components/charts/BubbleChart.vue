<script setup lang="ts">
import { Scatter } from '@unovis/ts';
import type { AnnotationItem, LengthUnit } from '@unovis/ts';
import { VisAnnotations, VisAxis, VisPlotline, VisScatter, VisTooltip, VisXYContainer } from '@unovis/vue';
import { computed } from 'vue';
import { buildAxisTicks } from '../../lib/charts/chart-axis';
import { midfiNcTipHtml } from '../../lib/charts/midfi-tip';
import type { MidfiNcTipRow } from '../../lib/charts/midfi-tip';
import { MIDFI_XY_TOOLTIP } from '../../lib/charts/unovis-xy-tooltip';
import type { ChartConfig } from '../chart';
import { ChartContainer } from '../chart';

/** One bubble: a position on both measures, and its size. */
export type BubbleChartPoint = {
    key: string | number;
    label: string;
    x: number;
    y: number;
    size: number;
    selected?: boolean;
};

/** What the quadrant lines cross at, and what each corner means. */
export type BubbleChartReference = {
    x: number;
    y: number;
    topLeft?: string;
    topRight?: string;
    bottomLeft?: string;
    bottomRight?: string;
};

/**
 * Two measures against each other, with a bubble's area for a third: Segments
 * by visits per month and spend per Visit, sized by Members. Optional lines
 * cross at a reference, splitting the plot into four named corners. One
 * colour: the tooltip names each bubble, and a selected one gets a dark ring.
 * A 2px surface ring parts bubbles that overlap. Clicking a bubble emits
 * `select` with its key.
 */
const props = withDefaults(
    defineProps<{
        points: BubbleChartPoint[];
        reference?: BubbleChartReference | null;
        /** Captions under the plot, for each axis. */
        xLabel: string;
        yLabel: string;
        /** The tooltip's rows for each measure. */
        xName: string;
        yName: string;
        sizeName: string;
        xFormatter?: (value: number) => string;
        yFormatter?: (value: number) => string;
        sizeFormatter?: (value: number) => string;
    }>(),
    {
        reference: null,
        xFormatter: (value: number) => String(value),
        yFormatter: (value: number) => String(value),
        sizeFormatter: (value: number) => String(value),
    },
);

const emit = defineEmits<{ select: [key: string | number] }>();

const COLOR = 'var(--midfi-color-dataviz-bar)';
const RING = 'var(--midfi-color-surface-white)';
const SELECTED_RING = 'var(--midfi-color-text-navy)';

const xTicks = computed(() => buildAxisTicks(Math.max(0, props.reference?.x ?? 0, ...props.points.map((point) => point.x)) * 1.1));
const yTicks = computed(() => buildAxisTicks(Math.max(0, props.reference?.y ?? 0, ...props.points.map((point) => point.y)) * 1.1));
const xDomain = computed<[number, number]>(() => [0, xTicks.value[0] || 1]);
const yDomain = computed<[number, number]>(() => [0, yTicks.value[0] || 1]);

// The selected bubbles last, so they draw on top.
const data = computed(() => [...props.points].sort((a, b) => Number(a.selected ?? false) - Number(b.selected ?? false)));

const x = (point: BubbleChartPoint) => point.x;
const y = (point: BubbleChartPoint) => point.y;
const size = (point: BubbleChartPoint) => point.size;
const strokeColor = (point: BubbleChartPoint) => (point.selected ? SELECTED_RING : RING);
const strokeWidth = (point: BubbleChartPoint) => (point.selected ? 3 : 2);

const formatXTick = (tick: number | Date): string => props.xFormatter(Number(tick));
const formatYTick = (tick: number | Date): string => props.yFormatter(Number(tick));

const chartConfig: ChartConfig = { points: { color: COLOR } };

// Each corner's name, inside the plot's own corner: Annotations measure from the
// plot area, so they clear the axes whatever width the tick labels take. A
// name's frame is CORNER_WIDTH wide from its x; a right one aligns to the
// frame's right end.
const CORNER_INSET = 6;
const CORNER_WIDTH = 40;

// A length back from the far edge. Unovis's parseUnit evaluates calc(), but its
// LengthUnit type doesn't list it yet.
const fromEnd = (percent: number, px: number): LengthUnit => `calc(${percent}% - ${px}px)` as LengthUnit;
const CORNER_FONT_SIZE = 12;
const corners = computed<AnnotationItem[]>(() => {
    const reference = props.reference;

    if (!reference) {
        return [];
    }

    const corner = (text: string | undefined, right: boolean, bottom: boolean): AnnotationItem | null =>
        text
            ? {
                  content: { text, fontSize: CORNER_FONT_SIZE, lineHeight: 1.3 },
                  x: right ? fromEnd(100 - CORNER_WIDTH, CORNER_INSET) : CORNER_INSET,
                  y: bottom ? fromEnd(100, CORNER_INSET) : CORNER_INSET,
                  width: `${CORNER_WIDTH}%`,
                  textAlign: right ? 'right' : 'left',
                  verticalAlign: bottom ? 'bottom' : 'top',
              }
            : null;

    return [
        corner(reference.topLeft, false, false),
        corner(reference.topRight, true, false),
        corner(reference.bottomLeft, false, true),
        corner(reference.bottomRight, true, true),
    ].filter((item): item is AnnotationItem => item !== null);
});

function tipHtml(point: BubbleChartPoint): string {
    const rows: MidfiNcTipRow[] = [
        { key: props.sizeName, value: props.sizeFormatter(point.size) },
        { key: props.xName, value: props.xFormatter(point.x) },
        { key: props.yName, value: props.yFormatter(point.y) },
    ];

    return midfiNcTipHtml(point.label, rows);
}

const triggers = { [Scatter.selectors.point]: tipHtml };
const events = { [Scatter.selectors.point]: { click: (point: BubbleChartPoint) => emit('select', point.key) } };
</script>

<template>
    <div v-if="points.length > 0" class="midfi-trend midfi-trend--snap midfi-bubbles flex flex-col gap-2">
        <ChartContainer :config="chartConfig" class="midfi-trendwrap h-auto w-full **:data-vis-xy-container:min-h-0">
            <VisXYContainer :data="data" :x-domain="xDomain" :y-domain="yDomain" :padding="{ top: 12, bottom: 4, left: 4, right: 16 }">
                <VisPlotline v-if="reference" axis="x" :value="reference.x" color="var(--midfi-color-dataviz-baseline)" :line-width="1" line-style="dash" />
                <VisPlotline v-if="reference" axis="y" :value="reference.y" color="var(--midfi-color-dataviz-baseline)" :line-width="1" line-style="dash" />
                <VisAnnotations v-if="corners.length > 0" :items="corners" />
                <VisScatter
                    :x="x"
                    :y="y"
                    :size="size"
                    :size-range="[8, 44]"
                    :color="COLOR"
                    :stroke-color="strokeColor"
                    :stroke-width="strokeWidth"
                    cursor="pointer"
                    :events="events"
                />
                <VisAxis type="y" :tick-values="yTicks" :tick-format="formatYTick" :grid-line="false" :tick-line="false" :domain-line="true" />
                <VisAxis type="x" :tick-values="xTicks" :tick-format="formatXTick" :grid-line="false" :tick-line="true" :domain-line="true" />
                <VisTooltip v-bind="MIDFI_XY_TOOLTIP" :triggers="triggers" />
            </VisXYContainer>
        </ChartContainer>
        <div class="flex justify-between text-xs text-muted-foreground">
            <span>↑ {{ yLabel }}</span>
            <span>{{ xLabel }} →</span>
        </div>
    </div>
</template>

<style scoped>
.midfi-bubbles .midfi-trendwrap {
    aspect-ratio: 4 / 3;
    cursor: default;
}

/* The corner names sit under the bubbles and never take a pointer. */
.midfi-bubbles {
    --vis-annotations-text-color: var(--midfi-color-text-muted);
}

.midfi-bubbles :deep([class*='annotation']) {
    pointer-events: none;
}
</style>
