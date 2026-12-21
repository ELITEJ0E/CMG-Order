<script setup lang="ts">
withDefaults(
    defineProps<{
        /** Already translated by the caller. */
        title?: string;
        /** Already translated by the caller. */
        message: string;
        /** `panel` = full Midfi panel empty; `inline` = compact body empty. */
        variant?: 'panel' | 'inline';
        /** Optional min-height utility for inline empties (e.g. map/table panels). */
        minHeightClass?: string;
    }>(),
    {
        variant: 'panel',
    },
);
</script>

<template>
    <div
        class="midfi-empty"
        :class="[
            variant === 'panel' ? 'midfi-empty--panel' : '',
            minHeightClass,
        ]"
    >
        <p v-if="title" class="midfi-empty-title">
            {{ title }}
        </p>
        <p class="midfi-empty-msg">
            {{ message }}
        </p>
        <slot />
    </div>
</template>
