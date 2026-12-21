<script setup lang="ts">
/**
 * One section of the data status popover (hi-fi v0.1 `.u1-ds-pop`; CDP prototype v1.1 `.sp-sec`): a heading, then its
 * lines and actions. Sections after the first are ruled off. Its lines take the classes `DataStatusLine` and
 * `DataStatusNote` (a grey note) hold.
 */
defineProps<{
    /** Already translated. */
    heading: string;
}>();

defineSlots<{ default?: () => unknown }>();
</script>

<template>
    <section class="px-(--sp-5) py-(--sp-4) not-first:border-t not-first:border-(--line)" data-slot="data-status-section">
        <h2 class="mb-(--sp-1) text-(length:--t-body) font-(--fw-bold) text-(--ink)">{{ heading }}</h2>
        <slot />
    </section>
</template>
