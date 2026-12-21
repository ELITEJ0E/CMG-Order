<script setup lang="ts">
import { SidebarTrigger } from '../sidebar';

defineProps<{
    /** Already translated. */
    title: string;
    /** A quiet label after the title, such as the kind of record a detail page shows. Already translated. */
    subtitle?: string;
    /** Accessible name of the mobile sidebar trigger. */
    toggleSidebarLabel: string;
}>();

defineSlots<{
    /** Controls after the title that wrap onto a second row, such as the Dashboard's filter pills. */
    filters?: () => unknown;
    /** Controls pinned to the right, such as the language switch. */
    actions?: () => unknown;
}>();
</script>

<template>
    <div class="sticky-bar">
        <SidebarTrigger class="md:hidden" :label="toggleSidebarLabel" />
        <h1 class="midfi-top-title">
            {{ title }}
            <span v-if="subtitle" class="midfi-top-subtitle">{{ subtitle }}</span>
        </h1>

        <div v-if="$slots.filters" class="filters">
            <slot name="filters" />
        </div>

        <div class="top-actions">
            <slot name="actions" />
        </div>
    </div>
</template>
