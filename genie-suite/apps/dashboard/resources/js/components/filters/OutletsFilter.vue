<script setup lang="ts">
import { FilterPill } from '@genie/ui/components/period-filter';
import { Popover, PopoverContent } from '@genie/ui/components/popover';
import { IconMapPin } from '@tabler/icons-vue';
import { computed, ref } from 'vue';
import OutletsPicker from '@/components/filters/OutletsPicker.vue';
import { __ } from '@/i18n';
import { outletsLabel, pillText } from '@/lib/filter-pill';
import type { DashboardFilterOption } from '@/types/dashboard';

/**
 * The Outlets pill and its popover of the outlets by region
 * (`OutletsPicker`). Each tick applies at once.
 */
const props = defineProps<{
    options: DashboardFilterOption[];
    /** The chosen outlet ids; none is All. */
    modelValue: string[];
}>();

const emit = defineEmits<{
    'update:modelValue': [ids: string[]];
}>();

/* The pill takes the attributes (a class from the bar): the popover root draws nothing. */
defineOptions({ inheritAttrs: false });

const open = ref(false);

const name = computed(() => __('Outlets'));
const label = computed(() =>
    pillText(outletsLabel(props.modelValue, props.options), name.value),
);
</script>

<template>
    <Popover v-model:open="open">
        <FilterPill
            v-bind="$attrs"
            :icon="IconMapPin"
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
            class="filter-pop filter-dim filter-outlets"
            :aria-label="name"
        >
            <OutletsPicker
                :options="options"
                :model-value="modelValue"
                @update:model-value="emit('update:modelValue', $event)"
            />
        </PopoverContent>
    </Popover>
</template>
