<script setup lang="ts">
import { cn } from '@genie/ui/lib/utils';

const props = withDefaults(
    defineProps<{
        value: number;
        marker?: number;
        fill?: string;
        showLabels?: boolean;
        class?: string;
    }>(),
    {
        showLabels: true,
    },
);
</script>

<template>
    <div :class="cn('flex flex-col justify-center gap-1.5', props.class)">
        <div
            class="relative h-2 w-full overflow-visible rounded-full"
            style="background: var(--line2)"
        >
            <div
                class="duration-slow relative h-full rounded-full transition-[width]"
                :style="{
                    width: `${Math.min(Math.max(props.value, 0), 100)}%`,
                    background: props.fill ?? 'var(--st-down)',
                }"
            >
                <div
                    v-if="props.marker !== undefined"
                    class="absolute top-1/2 -right-1 size-2.5 -translate-y-1/2 rounded-full border-2 bg-card"
                    style="border-color: var(--ink)"
                />
            </div>
            <div
                v-if="props.marker !== undefined"
                class="absolute top-[-3px] bottom-[-3px] z-[2] w-0.5 -translate-x-1/2 rounded-sm opacity-45"
                :style="{
                    left: `${props.marker}%`,
                    background: 'var(--ink3)',
                }"
            />
        </div>
        <div
            v-if="showLabels"
            class="flex justify-between text-[11px] font-semibold text-(--ink3)"
        >
            <span>0%</span>
            <span>100%</span>
        </div>
    </div>
</template>
