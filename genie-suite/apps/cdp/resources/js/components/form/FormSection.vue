<script setup lang="ts">
import { __ } from '@/i18n';

/**
 * One section of a form card (the CDP hi-fi Pattern Kit's `.tsec`, `builder.html`): what the section sets and why on
 * the left, its fields on the right; one column when the card is narrow.
 */
defineProps<{
    title: string;
    description?: string;
    /** The section may be left empty: "(Optional)" beside the title, for a field whose label is the title. */
    optional?: boolean;
    /** The fields take the card's whole width, under the title: a table, as the tiers ladder (the kit's `.tsec-wide`). */
    wide?: boolean;
}>();
</script>

<template>
    <section class="tsec" :class="{ 'tsec--wide': wide }">
        <div class="tsec-meta">
            <h2>{{ title }}<span v-if="optional" class="fld-opt"> ({{ __('Optional') }})</span></h2>
            <p v-if="description || $slots.description"><slot name="description">{{ description }}</slot></p>
        </div>
        <div class="tsec-ctrl">
            <slot />
        </div>
    </section>
</template>
