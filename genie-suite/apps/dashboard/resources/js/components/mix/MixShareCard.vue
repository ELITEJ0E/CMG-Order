<script setup lang="ts">
import { computed, useId } from 'vue';
import DeltaCell from '@/components/dashboard/DeltaCell.vue';
import { __ } from '@/i18n';
import { cellStatus, statusColor } from '@/lib/change-status';
import { parseIsoDate } from '@/lib/date-range';
import { rangeText } from '@/lib/date-text';
import { formatPercent } from '@/lib/format';
import { changeCell } from '@/lib/metrics';
import type { MixSharePointData } from '@/types/generated/Sales';

/**
 * One segment's share of net sales through the period (hi-fi v0.1 "Channel
 * Share Over Time" cards): the share, its move in points against the
 * comparison period, and a line day by day or week by week, scaled to its
 * own range (at least two points tall, so noise stays flat). The line is the
 * one spark line style (hi-fi v1.2, 52_sparks): 1.75px over a gradient of its
 * own colour, no end dot, coloured by the status of the share's move.
 */
const props = defineProps<{
    name: string;
    /** The daypart's hours, beside its name. */
    hours?: string;
    sharePct: number;
    previousSharePct: number | null;
    points: MixSharePointData[];
}>();

/** The smallest range the line is drawn over, in points of share. */
const MIN_SPAN = 2;

const change = computed(() =>
    changeCell('percent', props.sharePct, props.previousSharePct),
);

const ink = computed(() => statusColor(cellStatus(change.value)));

const fillId = useId();

const line = computed(() => {
    const values = props.points.map((point) => point.sharePct);

    if (values.length < 2) {
        return null;
    }

    const low = Math.min(...values);
    const high = Math.max(...values);
    const span = Math.max(high - low, MIN_SPAN);
    const floor = (low + high) / 2 - span / 2;
    const xy = values.map((value, index) => ({
        x: (index / (values.length - 1)) * 100,
        y: 100 - ((value - floor) / span) * 100,
    }));

    const points = xy
        .map((p) => `${p.x.toFixed(2)},${p.y.toFixed(2)}`)
        .join(' ');

    // The line closed down to the foot, for the gradient under it.
    return { points, area: `${points} 100,100 0,100` };
});

/** The days the line covers, as the Guidelines write a range: "16–23 Oct". */
const range = computed(() => {
    const start = parseIsoDate(props.points[0]?.start);
    const end = parseIsoDate(props.points.at(-1)?.end);

    return start && end ? rangeText({ start, end }) : null;
});
</script>

<template>
    <article class="share-card" :aria-label="name">
        <header class="share-card-head">
            <h4>{{ name }}</h4>
            <span v-if="hours" class="share-card-hours">{{ hours }}</span>
        </header>
        <div class="share-card-row">
            <span class="share-card-fig">{{ formatPercent(sharePct) }}</span>
            <DeltaCell v-if="change.value" v-bind="change" />
        </div>
        <div
            class="share-card-plot"
            :style="{ '--spark-ink': ink }"
            aria-hidden="true"
        >
            <svg v-if="line" viewBox="0 0 100 100" preserveAspectRatio="none">
                <defs>
                    <linearGradient :id="fillId" x1="0" y1="0" x2="0" y2="1">
                        <stop
                            offset="0%"
                            stop-color="currentColor"
                            stop-opacity="0.22"
                        />
                        <stop
                            offset="100%"
                            stop-color="currentColor"
                            stop-opacity="0"
                        />
                    </linearGradient>
                </defs>
                <polygon :fill="`url(#${fillId})`" :points="line.area" />
                <polyline
                    :points="line.points"
                    vector-effect="non-scaling-stroke"
                />
            </svg>
        </div>
        <p v-if="range" class="share-card-range">
            {{ range }}
        </p>
        <p v-else class="share-card-range">{{ __('No sales') }}</p>
    </article>
</template>
