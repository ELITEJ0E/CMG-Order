<script setup lang="ts">
/**
 * Tabs between a page's views, drawn as the design system's segmented switch (`.seg-switch`; CDP hi-fi v1.0's member
 * tabs): the chosen one white and raised.
 */
defineProps<{
    tabs: { key: string; label: string }[];
    modelValue: string;
    label: string;
}>();

const emit = defineEmits<{ 'update:modelValue': [key: string] }>();
</script>

<template>
    <div class="seg-switch seg-tabs" role="tablist" :aria-label="label">
        <button
            v-for="tab in tabs"
            :key="tab.key"
            type="button"
            role="tab"
            :aria-selected="tab.key === modelValue"
            :data-test="`tab-${tab.key}`"
            @click="emit('update:modelValue', tab.key)"
        >
            {{ tab.label }}
        </button>
    </div>
</template>
