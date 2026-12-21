<script setup lang="ts">
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@genie/ui/components/popover';
import { IconColumns3 } from '@tabler/icons-vue';
import { computed, ref, watch } from 'vue';
import FilterCheck from '@/components/filters/FilterCheck.vue';
import { __ } from '@/i18n';

export interface EditableColumn {
    key: string;
    label: string;
    /** The heading the column is listed under: "Sales", "Profitability". */
    section?: string;
}

/**
 * Edit Columns on a table's toolbar (hi-fi v1.2 All Items and All Outlets,
 * .bz-colpop): the columns listed under their sections, each section in
 * alphabetical order, ticked while shown. Ticks are staged: Save shows them,
 * Cancel or closing leaves the table as it was, and Reset to Default ticks
 * the table's own columns again. The v-model is the shown column keys, in
 * the table's order.
 */
const props = defineProps<{
    columns: EditableColumn[];
    modelValue: string[];
    /** The columns a table shows until someone edits them. */
    defaults: string[];
}>();

const emit = defineEmits<{
    'update:modelValue': [keys: string[]];
}>();

const open = ref(false);
const draft = ref<string[]>([]);

watch(open, (opened) => {
    if (opened) {
        draft.value = [...props.modelValue];
    }
});

const sections = computed(() => {
    const bySection = new Map<string, EditableColumn[]>();

    for (const column of props.columns) {
        const section = column.section ?? '';
        bySection.set(section, [...(bySection.get(section) ?? []), column]);
    }

    return [...bySection].map(([title, columns]) => ({
        title,
        columns: [...columns].sort((a, b) => a.label.localeCompare(b.label)),
    }));
});

function toggle(key: string) {
    draft.value = draft.value.includes(key)
        ? draft.value.filter((shown) => shown !== key)
        : [...draft.value, key];
}

function save() {
    emit(
        'update:modelValue',
        props.columns
            .map((column) => column.key)
            .filter((key) => draft.value.includes(key)),
    );
    open.value = false;
}
</script>

<template>
    <Popover v-model:open="open">
        <PopoverTrigger as-child>
            <button type="button" class="wt-btn">
                <IconColumns3 aria-hidden="true" />
                {{ __('Edit Columns') }}
            </button>
        </PopoverTrigger>
        <PopoverContent
            align="end"
            :side-offset="8"
            class="filter-pop cols-pop"
            :aria-label="__('Edit Columns')"
        >
            <div class="cols-list">
                <div
                    v-for="section in sections"
                    :key="section.title"
                    class="cols-group"
                    role="group"
                    :aria-label="section.title || __('Columns')"
                >
                    <div v-if="section.title" class="cols-head">
                        {{ section.title }}
                    </div>
                    <FilterCheck
                        v-for="column in section.columns"
                        :key="column.key"
                        :checked="draft.includes(column.key)"
                        @toggle="toggle(column.key)"
                    >
                        <span class="filter-chkrow-text">{{
                            column.label
                        }}</span>
                    </FilterCheck>
                </div>
            </div>
            <div class="cols-foot">
                <button
                    type="button"
                    class="cols-reset"
                    @click="draft = [...defaults]"
                >
                    {{ __('Reset to Default') }}
                </button>
                <span class="filter-acts">
                    <button
                        type="button"
                        class="filter-btn filter-btn--ghost"
                        @click="open = false"
                    >
                        {{ __('Cancel') }}
                    </button>
                    <button
                        type="button"
                        class="filter-btn filter-btn--primary"
                        @click="save"
                    >
                        {{ __('Save') }}
                    </button>
                </span>
            </div>
        </PopoverContent>
    </Popover>
</template>
