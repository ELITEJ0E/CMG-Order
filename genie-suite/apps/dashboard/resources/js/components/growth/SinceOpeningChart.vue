<script setup lang="ts">
import { useExportSection } from '@genie/ui/lib/page-export';
import { numberCell, textCell } from '@genie/ui/lib/page-export';
import { computed } from 'vue';
import { __ } from '@/i18n';
import { formatCompactCurrency, formatRinggit } from '@/lib/format';
import { axisTicks } from '@/lib/hours';
import type { NewOutletRowData } from '@/types/generated/Outlets';

/**
 * Sales Since Opening (hi-fi v0.1): each new outlet's net sales week by week
 * from its opening, against the median mature outlet's week in the period,
 * drawn as a flat line. Up to five outlets, in the series colours.
 */
const props = defineProps<{
    outlets: NewOutletRowData[];
    maturePerWeek: number | null;
    matureCount: number;
}>();

const LIMIT = 5;
const W = 100;
const H = 100;

const shown = computed(() =>
    props.outlets.filter((o) => o.weekly.length > 0).slice(0, LIMIT),
);
const weeks = computed(() =>
    Math.max(1, ...shown.value.map((o) => o.weekly.length)),
);
const ticks = computed(() =>
    axisTicks(
        Math.max(
            props.maturePerWeek ?? 0,
            ...shown.value.flatMap((o) => o.weekly),
        ),
        4,
    ),
);
const top = computed(() => ticks.value.at(-1) || 1);

/** One decimal when a tick falls between thousands (RM 1.5k), else none. */
const tickDecimals = computed(() =>
    ticks.value.some((tick) => tick >= 1000 && tick % 1000 !== 0) ? 1 : 0,
);

function x(week: number): number {
    return weeks.value === 1 ? W / 2 : (week / (weeks.value - 1)) * W;
}

function y(value: number): number {
    return H - (value / top.value) * H;
}

function line(weekly: number[]): string {
    return weekly
        .map((value, week) => `${x(week).toFixed(2)},${y(value).toFixed(2)}`)
        .join(' ');
}

function ringgit(value: number) {
    return numberCell(value, formatRinggit(value));
}

/**
 * The chart in the Excel export: a row a week since opening, a column each
 * outlet drawn, then the median mature outlet's week.
 */
useExportSection(() => {
    if (shown.value.length === 0) {
        return null;
    }

    const median = props.maturePerWeek;

    return {
        title: __('Net sales a week since opening'),
        columns: [
            __('Week'),
            ...shown.value.map((outlet) => outlet.name),
            ...(median !== null
                ? [
                      __('Median of :count mature outlets', {
                          count: String(props.matureCount),
                      }),
                  ]
                : []),
        ],
        rows: Array.from({ length: weeks.value }, (_, week) => [
            numberCell(week + 1, String(week + 1)),
            ...shown.value.map((outlet) =>
                week < outlet.weekly.length
                    ? ringgit(outlet.weekly[week])
                    : textCell(null),
            ),
            ...(median !== null ? [ringgit(median)] : []),
        ]),
    };
});

/** The first, middle and last week, as the x axis. */
const weekTicks = computed(() =>
    [...new Set([1, Math.round((weeks.value + 1) / 2), weeks.value])].filter(
        (week) => week >= 1,
    ),
);
</script>

<template>
    <figure class="since-open">
        <figcaption class="since-open-key">
            <span
                v-for="(outlet, index) in shown"
                :key="outlet.key"
                class="since-open-key-item"
            >
                <i :style="{ background: `var(--d${index + 1})` }" />
                {{ outlet.name }}
            </span>
            <span v-if="maturePerWeek !== null" class="since-open-key-item">
                <i class="is-median" />
                {{
                    __('Median of :count mature outlets, :value a week', {
                        count: String(matureCount),
                        value: formatRinggit(maturePerWeek),
                    })
                }}
            </span>
        </figcaption>
        <div class="since-open-plot">
            <div class="since-open-axis" aria-hidden="true">
                <span
                    v-for="tick in ticks"
                    :key="tick"
                    :style="{ bottom: `${(tick / top) * 100}%` }"
                    >{{ formatCompactCurrency(tick, tickDecimals) }}</span
                >
            </div>
            <div class="since-open-area">
                <i
                    v-for="tick in ticks"
                    :key="tick"
                    class="since-open-grid"
                    :style="{ bottom: `${(tick / top) * 100}%` }"
                    aria-hidden="true"
                />
                <svg
                    :viewBox="`0 0 ${W} ${H}`"
                    preserveAspectRatio="none"
                    role="img"
                    :aria-label="__('Net sales a week since opening')"
                >
                    <line
                        v-if="maturePerWeek !== null"
                        class="since-open-median"
                        x1="0"
                        :x2="W"
                        :y1="y(maturePerWeek)"
                        :y2="y(maturePerWeek)"
                        vector-effect="non-scaling-stroke"
                    />
                    <polyline
                        v-for="(outlet, index) in shown"
                        :key="outlet.key"
                        :points="line(outlet.weekly)"
                        :style="{ stroke: `var(--d${index + 1})` }"
                        vector-effect="non-scaling-stroke"
                    />
                </svg>
                <div class="since-open-x" aria-hidden="true">
                    <span
                        v-for="week in weekTicks"
                        :key="week"
                        :style="{ left: `${x(week - 1)}%` }"
                        >{{ week }}</span
                    >
                </div>
            </div>
        </div>
        <p class="since-open-caption">{{ __('Weeks since opening') }}</p>
    </figure>
</template>
