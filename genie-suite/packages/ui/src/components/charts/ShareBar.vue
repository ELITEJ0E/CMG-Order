<script setup lang="ts">
import { computed } from 'vue';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '../tooltip';

/** One part of the whole. */
export type ShareBarSegment = {
    key: string;
    label: string;
    value: number;
    color: string;
};

/**
 * A 100% stacked bar: how a whole splits, such as a stage's Members by tier.
 * Segments keep the order given, parted by a 2px surface gap, with the ends
 * rounded. Hovering a segment names it with its value and share.
 */
const props = withDefaults(
    defineProps<{
        segments: ShareBarSegment[];
        /** Names the whole for assistive technology, e.g. "Active Members by tier". */
        label: string;
        valueFormatter?: (value: number) => string;
        shareFormatter?: (share: number) => string;
    }>(),
    {
        valueFormatter: (value: number) => value.toLocaleString(),
        shareFormatter: (share: number) => `${Math.round(share * 100)}%`,
    },
);

const total = computed(() => props.segments.reduce((sum, segment) => sum + segment.value, 0));

const parts = computed(() =>
    props.segments
        .filter((segment) => segment.value > 0)
        .map((segment) => ({ ...segment, share: total.value === 0 ? 0 : segment.value / total.value })),
);

const summary = computed(() =>
    `${props.label}: ${parts.value.map((part) => `${part.label} ${props.shareFormatter(part.share)}`).join(', ')}`,
);
</script>

<template>
    <TooltipProvider :delay-duration="100">
        <div class="flex h-2 w-full min-w-16 gap-[2px]" role="img" :aria-label="summary">
            <Tooltip v-for="part in parts" :key="part.key">
                <TooltipTrigger as-child>
                    <span
                        class="h-full min-w-[3px] first:rounded-l-full last:rounded-r-full"
                        :style="{ flexGrow: part.share, flexBasis: 0, background: part.color }"
                        :data-share-segment="part.key"
                    />
                </TooltipTrigger>
                <TooltipContent>
                    {{ part.label }}: {{ valueFormatter(part.value) }} ({{ shareFormatter(part.share) }})
                </TooltipContent>
            </Tooltip>
        </div>
    </TooltipProvider>
</template>
