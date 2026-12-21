<script setup lang="ts" generic="T extends string">
/**
 * A switch between a card's views (hi-fi v0.1 spec, Switches): a segmented
 * control of words at the right of the card's title row. Underline tabs are
 * kept for separate sections.
 */
const model = defineModel<T>({ required: true });

defineProps<{
    options: { value: T; label: string }[];
    /** What the switch chooses, such as the card's title. */
    ariaLabel: string;
}>();
</script>

<template>
    <div class="seg-switch" role="group" :aria-label="ariaLabel">
        <button
            v-for="option in options"
            :key="option.value"
            type="button"
            :aria-pressed="model === option.value"
            @click="model = option.value"
        >
            {{ option.label }}
        </button>
    </div>
</template>
