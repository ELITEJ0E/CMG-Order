<script setup lang="ts">
import { Popover, PopoverContent, PopoverTrigger } from '@genie/ui/components/popover';
import { IconColumns3 } from '@tabler/icons-vue';
import { computed, ref, watch } from 'vue';
import { __, formatNumber } from '@/i18n';
import FilterCheck from './FilterCheck.vue';

export interface EditableColumn {
    key: string;
    label: string;
    /** The heading the column is listed under: "Member", "Engagement". */
    section?: string;
}

/**
 * Edit Columns on a list's toolbar (the design system's `.cols-pop`; CDP hi-fi v1.0 adds the search and the count):
 * the columns under their sections, each in alphabetical order, ticked while shown. Ticks are staged: Save shows them,
 * Cancel or closing leaves the list as it was, Reset to Default ticks the list's own columns again. The v-model is
 * the shown keys in the list's order.
 */
const props = defineProps<{
    columns: EditableColumn[];
    modelValue: string[];
    defaults: string[];
}>();

const emit = defineEmits<{ 'update:modelValue': [keys: string[]] }>();

const open = ref(false);
const draft = ref<string[]>([]);
const query = ref('');

watch(open, (opened) => {
    if (opened) {
        draft.value = [...props.modelValue];
        query.value = '';
    }
});

const sections = computed(() => {
    const words = query.value.trim().toLowerCase();
    const bySection = new Map<string, EditableColumn[]>();

    for (const column of props.columns) {
        if (words && !column.label.toLowerCase().includes(words)) {
            continue;
        }

        const section = column.section ?? '';
        bySection.set(section, [...(bySection.get(section) ?? []), column]);
    }

    return [...bySection].map(([title, columns]) => ({ title, columns: [...columns].sort((a, b) => a.label.localeCompare(b.label)) }));
});

const ticked = computed(() => props.columns.filter((column) => draft.value.includes(column.key)).length);
const allTicked = computed<boolean | 'mixed'>(() => (ticked.value === props.columns.length ? true : ticked.value === 0 ? false : 'mixed'));

function toggle(key: string): void {
    draft.value = draft.value.includes(key) ? draft.value.filter((shown) => shown !== key) : [...draft.value, key];
}

function toggleAll(): void {
    draft.value = allTicked.value === true ? [] : props.columns.map((column) => column.key);
}

function save(): void {
    emit('update:modelValue', props.columns.map((column) => column.key).filter((key) => draft.value.includes(key)));
    open.value = false;
}
</script>

<template>
    <Popover v-model:open="open">
        <PopoverTrigger as-child>
            <button type="button" class="wt-btn" data-test="edit-columns">
                <IconColumns3 aria-hidden="true" />
                {{ __('Edit Columns') }}
            </button>
        </PopoverTrigger>
        <PopoverContent align="end" :side-offset="8" :collision-padding="12" class="filter-pop cols-pop" :aria-label="__('Edit Columns')">
            <div class="cols-top">
                <input v-model="query" type="search" class="filter-dim-q" :placeholder="__('Search columns')" :aria-label="__('Search columns')" />
                <div class="cols-count">
                    <span>{{ __(':picked of :of selected', { picked: formatNumber(ticked), of: formatNumber(columns.length) }) }}</span>
                </div>
                <FilterCheck class="filter-chkrow--all" :checked="allTicked" @toggle="toggleAll">
                    <span class="filter-chkrow-text">{{ __('Select all') }}</span>
                </FilterCheck>
            </div>
            <div class="cols-list">
                <div v-for="section in sections" :key="section.title" class="cols-group" role="group" :aria-label="section.title || __('Columns')">
                    <div v-if="section.title" class="cols-head">{{ section.title }}</div>
                    <FilterCheck v-for="column in section.columns" :key="column.key" :checked="draft.includes(column.key)" :data-test="`column-pick-${column.key}`" @toggle="toggle(column.key)">
                        <span class="filter-chkrow-text">{{ column.label }}</span>
                    </FilterCheck>
                </div>
                <p v-if="sections.length === 0" class="filter-dim-none">{{ __('Nothing matches “:query”', { query }) }}</p>
            </div>
            <div class="cols-foot">
                <button type="button" class="cols-reset" @click="draft = [...defaults]">{{ __('Reset to Default') }}</button>
                <span class="filter-acts">
                    <button type="button" class="filter-btn filter-btn--ghost" @click="open = false">{{ __('Cancel') }}</button>
                    <button type="button" class="filter-btn filter-btn--primary" data-test="columns-save" @click="save">{{ __('Save') }}</button>
                </span>
            </div>
        </PopoverContent>
    </Popover>
</template>
