<script setup lang="ts">
import { __ } from '@/i18n';

/**
 * A view section's summary row (CDP prototype v1.1 `shell.js` `BK.row`): the setting's name, and a line under it on what
 * it does, on the left; its value on the right, or "Not set". The value slot holds anything richer (a switch, a chip,
 * a figure with a line under it).
 */
defineProps<{
    label: string;
    desc?: string;
    /** The setting's value in words; null reads "Not set". */
    value?: string | null;
    /** The value over a line of its own, both right-aligned (a figure and its pace). */
    stack?: boolean;
}>();

defineSlots<{
    default?: () => unknown;
    /** In place of the label: the name with a mark beside it (a channel's icon). */
    label?: () => unknown;
    /** More under the line: where the setting is managed. */
    desc?: () => unknown;
}>();
</script>

<template>
    <div class="mac-row">
        <slot name="label">
            <div class="min-w-0">
                <div class="mac-row-k">{{ label }}</div>
                <div v-if="desc" class="mac-row-d">{{ desc }}</div>
                <slot name="desc" />
            </div>
        </slot>
        <div class="mac-row-v" :class="{ 'mac-row-v--stack': stack }">
            <slot>
                <span v-if="value === null" class="vrow-notset">{{ __('Not set') }}</span>
                <template v-else>{{ value }}</template>
            </slot>
        </div>
    </div>
</template>
