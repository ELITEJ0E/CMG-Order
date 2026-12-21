<script setup lang="ts">
import { FilterPill } from '@genie/ui/components/period-filter';
import { Popover, PopoverContent } from '@genie/ui/components/popover';
import { computed, ref } from 'vue';
import type { Component } from 'vue';
import DimensionPicker from '@/components/filters/DimensionPicker.vue';
import { __ } from '@/i18n';
import { dimensionLabel, pillText } from '@/lib/filter-pill';
import type { DashboardFilterOption } from '@/types/dashboard';

/**
 * A dimension's pill and its popover of checkboxes (`DimensionPicker`).
 * Each tick applies at once.
 */
const props = defineProps<{
    /** The dimension's name, translated: "Channels". */
    name: string;
    icon: Component;
    options: DashboardFilterOption[];
    /** The chosen ids; none is All. */
    modelValue: string[];
}>();

const emit = defineEmits<{
    'update:modelValue': [ids: string[]];
}>();

/* The pill takes the attributes (a class from the bar): the popover root draws nothing. */
defineOptions({ inheritAttrs: false });

const open = ref(false);

const label = computed(() =>
    pillText(dimensionLabel(props.modelValue, props.options), props.name),
);
</script>

<template>
    <Popover v-model:open="open">
        <FilterPill
            v-bind="$attrs"
            :icon="icon"
            :label="label"
            :applied="modelValue.length > 0"
            :open="open"
            :clear-label="__('Clear the :name filter', { name })"
            chevron
            @clear="emit('update:modelValue', [])"
        />
        <PopoverContent
            align="start"
            :side-offset="8"
            :collision-padding="12"
            class="filter-pop filter-dim"
            :aria-label="name"
        >
            <DimensionPicker
                :name="name"
                :options="options"
                :model-value="modelValue"
                @update:model-value="emit('update:modelValue', $event)"
            />
        </PopoverContent>
    </Popover>
</template>
