<script setup lang="ts">
import { computed, ref, toRef } from 'vue';
import FilterCheck from '@/components/filters/FilterCheck.vue';
import { useLiveSelection } from '@/composables/useLiveSelection';
import { __ } from '@/i18n';
import { groupChecked } from '@/lib/filter-pill';
import type { DashboardFilterOption } from '@/types/dashboard';

/**
 * A dimension's checkboxes (hi-fi v0.1 spec, Filters): Select All, Reset |
 * Clear, the options (searchable over 10), then how many are selected. Each
 * tick applies at once. It starts from the filter as applied each time it
 * opens and applies what is left when it closes, so it lives only while open:
 * in the pill's popover (`DimensionFilter`) or a row of the Filters sheet.
 */
const props = defineProps<{
    /** The dimension's name, translated: "Channels". */
    name: string;
    options: DashboardFilterOption[];
    /** The chosen ids; none is All. */
    modelValue: string[];
}>();

const emit = defineEmits<{
    'update:modelValue': [ids: string[]];
}>();

const query = ref('');
const selection = useLiveSelection(
    toRef(props, 'options'),
    toRef(props, 'modelValue'),
    (ids) => emit('update:modelValue', ids),
);
selection.hydrate();

const searchable = computed(() => props.options.length > 10);

const shown = computed(() => {
    const q = query.value.trim().toLowerCase();

    return q
        ? props.options.filter((o) => o.label.toLowerCase().includes(q))
        : props.options;
});
</script>

<template>
    <div class="filter-dim-head">
        <FilterCheck
            class="filter-chkrow--all"
            :checked="
                groupChecked(selection.draft.value.length, options.length)
            "
            @toggle="selection.toggleAll"
        >
            {{ __('Select All') }}
        </FilterCheck>
        <span class="filter-dim-acts">
            <button type="button" @click="selection.reset">
                {{ __('Reset') }}
            </button>
            <i aria-hidden="true">|</i>
            <button type="button" @click="selection.clear">
                {{ __('Clear') }}
            </button>
        </span>
    </div>
    <input
        v-if="searchable"
        v-model="query"
        type="search"
        class="filter-dim-q"
        :placeholder="__('Search')"
        :aria-label="__('Search :name', { name })"
    />
    <div class="filter-dim-list" role="group" :aria-label="name">
        <FilterCheck
            v-for="option in shown"
            :key="option.id"
            :checked="selection.isChosen(option.id)"
            @toggle="selection.toggle(option.id)"
        >
            <span class="filter-chkrow-text">{{ option.label }}</span>
        </FilterCheck>
        <p v-if="shown.length === 0" class="filter-dim-none">
            {{ __('Nothing matches “:query”', { query }) }}
        </p>
    </div>
    <div class="filter-dim-foot">
        {{
            __(':count of :total selected', {
                count: String(selection.draft.value.length),
                total: String(options.length),
            })
        }}
    </div>
</template>
