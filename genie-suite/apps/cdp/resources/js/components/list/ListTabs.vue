<script setup lang="ts">
import HoverTip from '@/components/page/HoverTip.vue';
import { formatNumber } from '@/i18n';

/** A view of the list: `tip` says who it holds, on hover or focus (v1.1 `.tl-vt` `data-tip`). */
export type ListTab = { key: string; label: string; count?: number; tip?: string };

/**
 * Tabs over a list (CDP hi-fi v1.0 `.tl-vt`): each a view of the list with how many it holds,
 * the chosen one Beely blue and underlined.
 */
defineProps<{
    tabs: ListTab[];
    /** The chosen tab's key. */
    modelValue: string;
    /** What the tabs choose between, for screen readers. */
    label: string;
}>();

const emit = defineEmits<{ 'update:modelValue': [key: string] }>();
</script>

<template>
    <div class="list-tabs" role="tablist" :aria-label="label">
        <HoverTip v-for="tab in tabs" :key="tab.key" :tip="tab.tip">
            <button type="button" role="tab" :aria-selected="tab.key === modelValue" :data-test="`tab-${tab.key}`" @click="emit('update:modelValue', tab.key)">
                {{ tab.label }}
                <span v-if="tab.count !== undefined" class="list-tabs-n">{{ formatNumber(tab.count) }}</span>
            </button>
        </HoverTip>
    </div>
</template>
