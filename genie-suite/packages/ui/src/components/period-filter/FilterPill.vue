<script setup lang="ts">
import { IconChevronDown, IconX } from '@tabler/icons-vue';
import type { Component } from 'vue';
import { PopoverAnchor, PopoverTrigger } from '../popover';

/**
 * A filter bar's pill (hi-fi v0.1 spec, Filters; .bz-fpill): a 34px capsule
 * that opens its popover. Away from its default it turns Beely blue, with a
 * divider and an x that puts it back. Use it inside the filter's Popover.
 */
withDefaults(
    defineProps<{
        icon: Component;
        label: string;
        /** Away from its default. */
        applied: boolean;
        open: boolean;
        /** The x's accessible name: "Clear the Channels filter". */
        clearLabel: string;
        /** A dimension's chevron; the period and compare pills have none. */
        chevron?: boolean;
        title?: string;
    }>(),
    {
        chevron: false,
        title: undefined,
    },
);

defineEmits<{
    clear: [];
}>();

defineSlots<{
    /** Buttons beside the label, such as the period's ‹ ›. */
    steps?: () => unknown;
}>();
</script>

<template>
    <PopoverAnchor as-child>
        <span class="filter-pill" :class="{ 'is-on': applied, 'is-open': open }">
            <PopoverTrigger as-child>
                <button type="button" class="filter-pill-trigger" :title="title">
                    <component :is="icon" aria-hidden="true" />
                    <span class="filter-pill-label">{{ label }}</span>
                    <IconChevronDown v-if="chevron" class="filter-pill-chev" aria-hidden="true" />
                </button>
            </PopoverTrigger>
            <slot name="steps" />
            <template v-if="applied">
                <span class="filter-pill-div" aria-hidden="true" />
                <button type="button" class="filter-pill-clear" :aria-label="clearLabel" @click="$emit('clear')">
                    <IconX aria-hidden="true" />
                </button>
            </template>
        </span>
    </PopoverAnchor>
</template>
