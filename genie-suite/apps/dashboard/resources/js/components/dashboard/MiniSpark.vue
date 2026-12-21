<script setup lang="ts">
import { computed, useId } from 'vue';
import { statusColor } from '@/lib/change-status';
import type { ChangeStatus } from '@/lib/change-status';

/**
 * A 64 × 20 spark line (hi-fi v1.2, Live Updates' tiles): the shape of the
 * figure so far, no axis, no comparison, in the one spark line style (a
 * 1.75px line over a gradient of its own colour, no end dot), coloured by
 * the status of the change it sits beside. `fill` stretches it across its
 * box's width (the Live tile's foot): the shape scales, the line doesn't.
 */
const props = withDefaults(
    defineProps<{
        values: number[];
        status?: ChangeStatus;
        width?: number;
        height?: number;
        /** Stretch across the box's width instead of keeping `width`. */
        fill?: boolean;
    }>(),
    { status: 'flat', width: 64, height: 20 },
);

const fillId = useId();

/** Room for the line's round ends inside the box. */
const INSET = 1;

const points = computed(() => {
    const values = props.values;

    if (values.length < 2) {
        return [];
    }

    const low = Math.min(...values);
    const span = Math.max(...values) - low || 1;
    const w = props.width - 2 * INSET;
    const h = props.height - 2 * INSET;

    return values.map((value, index) => ({
        x: INSET + (index / (values.length - 1)) * w,
        y: INSET + h - ((value - low) / span) * h,
    }));
});

const line = computed(() =>
    points.value.map((p) => `${p.x.toFixed(1)},${p.y.toFixed(1)}`).join(' '),
);

/** The line closed down to the foot, for the gradient under it. */
const area = computed(() => {
    const first = points.value[0];
    const last = points.value.at(-1);

    return first && last
        ? `${line.value} ${last.x.toFixed(1)},${props.height} ${first.x.toFixed(1)},${props.height}`
        : '';
});
</script>

<template>
    <svg
        v-if="points.length"
        class="mini-spark"
        :class="{ 'mini-spark--fill': fill }"
        :style="{ '--spark-ink': statusColor(status) }"
        :width="fill ? undefined : width"
        :height="height"
        :viewBox="`0 0 ${width} ${height}`"
        :preserveAspectRatio="fill ? 'none' : undefined"
        aria-hidden="true"
    >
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
        <polygon :fill="`url(#${fillId})`" :points="area" />
        <polyline :points="line" />
    </svg>
</template>
