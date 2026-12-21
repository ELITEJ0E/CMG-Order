<script setup lang="ts">
import { cn } from '@genie/ui/lib/utils';
import type { StatusPillTone } from '@/types/dashboard-viz';

/**
 * A row's state as a word on its status colour (hi-fi v1.2 status tokens):
 * good on --st-up, watch on --st-warn, bad on --st-down, neutral on --st-flat.
 */
withDefaults(
    defineProps<{
        label: string;
        tone?: StatusPillTone;
        class?: string;
    }>(),
    { tone: 'neutral' },
);
</script>

<template>
    <span :class="cn('status-pill', `status-pill--${tone}`, $props.class)">
        {{ label }}
    </span>
</template>
