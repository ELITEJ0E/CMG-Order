<script setup lang="ts">
import { PopoverAnchor, PopoverTrigger } from '@genie/ui/components/popover';
import { IconChevronDown, IconX } from '@tabler/icons-vue';
import type { Component } from 'vue';

/**
 * A filter bar's pill (hi-fi v0.1 spec, Filters; .bz-fpill): a 34px capsule
 * that opens its popover. Away from its default it turns Beely blue, with a
 * divider and an x that puts it back. Use it inside the filter's Popover.
 * The Dashboard's FilterPill, copied (the CDP builds its own components).
 */
withDefaults(
    defineProps<{
        /** None on a card head's pick. */
        icon?: Component;
        label: string;
        /** Away from its default. */
        applied: boolean;
        open: boolean;
        /** The x's accessible name: "Clear the Channels filter". */
        clearLabel: string;
        /** A dimension's chevron; the period and compare pills have none. */
        chevron?: boolean;
        title?: string;
        /** Nothing left to choose, such as Compare's four picks. */
        disabled?: boolean;
        /** A card head's pick (CDP hi-fi v1.0 `.cd-pick`), such as Add to Compare: 32px, its label 12px in ink3. */
        small?: boolean;
    }>(),
    {
        icon: undefined,
        chevron: false,
        small: false,
        title: undefined,
        disabled: false,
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
        <span
            class="filter-pill"
            :class="{ 'is-on': applied, 'is-open': open, 'filter-pill--sm': small }"
        >
            <PopoverTrigger as-child>
                <button
                    type="button"
                    class="filter-pill-trigger"
                    :title="title"
                    :disabled="disabled"
                >
                    <component :is="icon" v-if="icon" aria-hidden="true" />
                    <span class="filter-pill-label">{{ label }}</span>
                    <IconChevronDown
                        v-if="chevron"
                        class="filter-pill-chev"
                        aria-hidden="true"
                    />
                </button>
            </PopoverTrigger>
            <slot name="steps" />
            <template v-if="applied">
                <span class="filter-pill-div" aria-hidden="true" />
                <button
                    type="button"
                    class="filter-pill-clear"
                    :aria-label="clearLabel"
                    @click="$emit('clear')"
                >
                    <IconX aria-hidden="true" />
                </button>
            </template>
        </span>
    </PopoverAnchor>
</template>
