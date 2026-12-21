<script setup lang="ts">
import { computed } from 'vue';
import type { Sketch } from './board';

/**
 * A block's grey sketch (the prototype's `.bz-eb-viz`): enough to tell a KPI
 * card from a trend, a bar list or a table at a glance. It is not the card's
 * figures. Each card draws one of four lines, picked by its id, so two KPI
 * cards side by side don't look the same.
 */
const props = defineProps<{
    sketch: Sketch;
    /** Picks the line. */
    seed: string;
    /** A short block: smaller marks, no labels. */
    compact?: boolean;
}>();

const LINES = [
    'M0 31 L12 27 L24 29 L36 21 L48 23 L60 15 L72 18 L84 10 L100 7',
    'M0 23 L12 26 L24 19 L36 22 L48 13 L60 17 L72 11 L84 14 L100 9',
    'M0 13 L12 17 L24 15 L36 23 L48 20 L60 27 L72 24 L84 29 L100 31',
    'M0 26 L14 20 L28 24 L42 16 L56 19 L70 12 L84 15 L100 11',
];

const hash = computed(() => {
    let h = 0;

    for (const char of props.seed) {
        h = (h * 31 + char.charCodeAt(0)) | 0;
    }

    return Math.abs(h);
});

function line(offset = 0): string {
    return LINES[(hash.value + offset) % LINES.length];
}

const COLS = [46, 58, 50, 66, 61, 72, 68, 80, 75, 88, 83, 94];
const BARS = [100, 70, 52, 40, 30, 18];
const RANK = [
    [52, 40, 36, 33, 30],
    [26, 22, 19, 15, 9],
];
</script>

<template>
    <span
        class="sk"
        :class="[`sk-${sketch}`, { 'sk--compact': compact }]"
        aria-hidden="true"
    >
        <template v-if="sketch === 'kpi'">
            <i class="sk-num" />
            <i class="sk-pill" />
            <svg
                class="sk-spark"
                viewBox="0 0 100 40"
                preserveAspectRatio="none"
            >
                <path class="sk-area" :d="`${line()} L100 40 L0 40 Z`" />
                <path class="sk-ln" :d="line()" />
            </svg>
        </template>

        <template v-else-if="sketch === 'trend'">
            <i class="sk-num" />
            <svg
                class="sk-spark"
                viewBox="0 0 100 40"
                preserveAspectRatio="none"
            >
                <path class="sk-gl" d="M0 4H100M0 15H100M0 26H100M0 37H100" />
                <path
                    class="sk-prev"
                    d="M0 29 L16 27 L33 26 L50 23 L66 22 L83 19 L100 18"
                />
                <path class="sk-ln" :d="line()" />
            </svg>
        </template>

        <template v-else-if="sketch === 'cols'">
            <i v-for="(h, i) in COLS" :key="i" :style="{ height: `${h}%` }" />
        </template>

        <template v-else-if="sketch === 'bars'">
            <span v-for="(w, i) in BARS" :key="i" class="sk-row">
                <i class="sk-t" />
                <i class="sk-bar" :style="{ width: `${w * 0.62}%` }" />
            </span>
        </template>

        <template v-else-if="sketch === 'rank'">
            <span v-for="(widths, c) in RANK" :key="c" class="sk-col">
                <i class="sk-h" />
                <span v-for="(w, i) in widths" :key="i" class="sk-row">
                    <i class="sk-t" />
                    <i class="sk-bar" :style="{ width: `${w}%` }" />
                </span>
            </span>
        </template>

        <template v-else-if="sketch === 'table' || sketch === 'tabtable'">
            <span v-if="sketch === 'tabtable'" class="sk-tabs">
                <i class="on" />
                <i />
            </span>
            <span
                v-for="r in 10"
                :key="r"
                class="sk-tr"
                :class="{ 'sk-th': r === 1 }"
            >
                <i />
                <i />
                <i />
                <i />
            </span>
        </template>

        <template v-else-if="sketch === 'brief'">
            <i class="sk-av" />
            <span class="sk-lines">
                <i style="width: 94%" />
                <i style="width: 86%" />
                <i style="width: 60%" />
            </span>
            <i class="sk-btn" />
        </template>

        <template v-else>
            <span v-for="b in 2" :key="b" class="sk-bay">
                <i class="sk-t" />
                <i class="sk-num" />
                <svg
                    class="sk-spark"
                    viewBox="0 0 100 40"
                    preserveAspectRatio="none"
                >
                    <path class="sk-ln" :d="line(b)" />
                </svg>
            </span>
        </template>
    </span>
</template>

<style scoped>
.sk {
    --sk-ink: color-mix(in srgb, var(--brand-ink) 9%, transparent);
    --sk-ink2: color-mix(in srgb, var(--brand-ink) 16%, transparent);
    --sk-fill: color-mix(in srgb, var(--beely-blue) 16%, transparent);
    --sk-line: color-mix(in srgb, var(--beely-blue) 58%, transparent);
    --sk-soft: color-mix(in srgb, var(--beely-blue) 7%, transparent);

    display: flex;
    min-width: 0;
    min-height: 0;
    flex: 1 1 auto;
    flex-direction: column;
    gap: 6px;
}

i {
    display: block;
    flex: none;
    border-radius: 3px;
    background: var(--sk-ink);
}

.sk-t {
    width: 42%;
    height: 5px;
}

.sk-num {
    width: 56%;
    height: 10px;
    border-radius: 4px;
    background: var(--sk-ink2);
}

.sk-pill {
    width: 26%;
    height: 7px;
    border-radius: 4px;
    background: var(--sk-fill);
}

.sk-spark {
    display: block;
    width: 100%;
    min-height: 12px;
    flex: 1 1 auto;
    overflow: visible;
}

.sk-ln {
    fill: none;
    stroke: var(--sk-line);
    stroke-width: 1.6;
    stroke-linecap: round;
    stroke-linejoin: round;
    vector-effect: non-scaling-stroke;
}

.sk-area {
    fill: var(--sk-soft);
    stroke: none;
}

.sk-gl {
    fill: none;
    stroke: var(--sk-ink);
    stroke-width: 1;
    vector-effect: non-scaling-stroke;
}

.sk-prev {
    fill: none;
    stroke: var(--sk-ink2);
    stroke-width: 1.4;
    stroke-dasharray: 3 3;
    vector-effect: non-scaling-stroke;
}

.sk-kpi .sk-spark {
    max-height: 48px;
    margin-top: auto;
}

.sk-trend .sk-num {
    width: 22%;
}

.sk-cols {
    flex-direction: row;
    align-items: flex-end;
    gap: 5%;
    padding: 0 2px;
    border-bottom: 1px solid var(--sk-ink2);
}

.sk-cols i {
    flex: 1 1 0;
    border-radius: 3px 3px 0 0;
    background: var(--sk-fill);
}

.sk-row {
    display: flex;
    flex: none;
    align-items: center;
    gap: 8px;
}

.sk-row .sk-t {
    width: 24%;
    flex: none;
}

.sk-bar {
    height: 7px;
    background: var(--sk-fill);
}

.sk-bars {
    gap: 8px;
}

.sk-rank {
    flex-direction: row;
    gap: 16px;
}

.sk-col {
    display: flex;
    min-width: 0;
    flex: 1 1 0;
    flex-direction: column;
    gap: 8px;
}

.sk-col .sk-h {
    width: 30%;
    height: 5px;
    margin-bottom: 2px;
    background: var(--sk-ink2);
}

.sk-col .sk-row .sk-t {
    width: 36%;
}

.sk-table,
.sk-tabtable {
    gap: 0;
}

.sk-tabs {
    display: flex;
    flex: none;
    gap: 4px;
    margin-bottom: 6px;
}

.sk-tabs i {
    width: 34px;
    height: 9px;
    border-radius: 5px;
}

.sk-tabs i.on {
    background: var(--sk-fill);
}

.sk-tr {
    display: flex;
    flex: none;
    align-items: center;
    gap: 10px;
    padding: 6px 0;
    border-top: 1px solid var(--sk-ink);
}

.sk-tr i {
    height: 5px;
    flex: 1 1 0;
}

.sk-tr i:first-child {
    flex: 2.2 1 0;
}

.sk-tr i:not(:first-child) {
    max-width: 14%;
    margin-left: auto;
}

.sk-th {
    padding-top: 0;
    border-top: 0;
}

.sk-th i {
    background: var(--sk-ink2);
}

.sk-brief {
    flex-direction: row;
    align-items: flex-start;
    gap: 10px;
}

.sk-av {
    width: 18px;
    height: 18px;
    border-radius: 50%;
    background: var(--sk-fill);
}

.sk-lines {
    display: flex;
    flex: 1 1 auto;
    flex-direction: column;
    gap: 7px;
    padding-top: 2px;
}

.sk-lines i {
    height: 6px;
}

.sk-btn {
    width: 46px;
    height: 14px;
    border-radius: 7px;
    background: var(--sk-fill);
}

.sk-live {
    flex-direction: row;
    gap: 8px;
}

.sk-bay {
    display: flex;
    min-width: 0;
    flex: 1 1 0;
    flex-direction: column;
    gap: 5px;
    padding: 6px;
    border: 1px solid var(--sk-ink);
    border-radius: 6px;
}

.sk-bay .sk-t {
    width: 60%;
    height: 4px;
}

.sk-bay .sk-num {
    width: 70%;
    height: 8px;
}

/* A short block at the board's scale: a quieter sketch (the prototype's `:not(.bz-eb-tall)`). */
.sk--compact {
    gap: 3px;
}

.sk--compact :is(.sk-pill, .sk-tabs, .sk-bay .sk-t, .sk-col .sk-h) {
    display: none;
}

.sk--compact.sk-kpi .sk-num {
    display: none;
}

.sk--compact .sk-num {
    height: 6px;
}

.sk--compact.sk-bars,
.sk--compact .sk-col {
    gap: 4px;
}

.sk--compact .sk-bar {
    height: 5px;
}

.sk--compact .sk-tr {
    padding: 3px 0;
}

.sk--compact .sk-tr i {
    height: 3px;
}

.sk--compact .sk-bay {
    padding: 0;
    border: 0;
}

.sk--compact .sk-lines {
    gap: 4px;
}

.sk--compact .sk-lines i {
    height: 4px;
}

.sk--compact .sk-av {
    width: 12px;
    height: 12px;
}

.sk--compact .sk-btn {
    width: 28px;
    height: 9px;
}
</style>
