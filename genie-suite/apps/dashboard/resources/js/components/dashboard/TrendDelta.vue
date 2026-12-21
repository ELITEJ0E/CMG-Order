<script setup lang="ts">
import { cn } from '@genie/ui/lib/utils';
import { computed } from 'vue';
import { changeText, trendStatus } from '@/lib/change-status';
import type { Better } from '@/lib/change-status';
import type { TrendDelta } from '@/types/dashboard';

const props = withDefaults(
    defineProps<{
        trend: TrendDelta;
        class?: string;
        variant?: 'default' | 'kpi';
        /** Which way is good (lib/change-status.ts). */
        better?: Better;
    }>(),
    {
        variant: 'default',
        better: 'higher',
    },
);

/** The status ink: good, bad, or flat within 1.0 of no change. */
const status = computed(() => trendStatus(props.trend, props.better));

const STATUS_INK = {
    good: 'text-(--st-up-ink)',
    bad: 'text-(--st-down-ink)',
    flat: 'text-(--st-flat-ink)',
} as const;

const arrowPath = computed(() => {
    if (props.trend.direction === 'up') {
        return 'M8 12V4M4 8l4-4 4 4';
    }

    if (props.trend.direction === 'down') {
        return 'M8 4v8M4 8l4 4 4-4';
    }

    return 'M4 8h8';
});

const hasVisibleContent = computed(
    () => props.trend.percentage !== '' || Boolean(props.trend.context),
);
</script>

<template>
    <div
        v-if="hasVisibleContent"
        :class="
            cn(
                'flex min-w-0 items-center',
                variant === 'kpi'
                    ? 'gap-0.5 text-[11px]'
                    : 'gap-1 text-xs font-medium',
                STATUS_INK[status],
                props.class,
            )
        "
    >
        <svg
            v-if="status !== 'flat' && trend.direction !== 'steady'"
            :class="
                cn('shrink-0', variant === 'kpi' ? 'size-[11px]' : 'size-2.5')
            "
            fill="none"
            stroke="currentColor"
            stroke-width="2"
            viewBox="0 0 16 16"
        >
            <path :d="arrowPath" />
        </svg>
        <span :class="cn('shrink-0', variant === 'kpi' && 'font-bold')">{{
            changeText(trend.percentage)
        }}</span>
        <span
            v-if="trend.context"
            :class="
                cn(
                    'truncate',
                    variant === 'kpi'
                        ? 'font-medium text-(--ink2)'
                        : 'text-(--ink)',
                )
            "
        >
            {{ trend.context }}
        </span>
    </div>
</template>
