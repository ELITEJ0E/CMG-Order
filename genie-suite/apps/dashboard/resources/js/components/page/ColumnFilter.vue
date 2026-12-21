<script setup lang="ts">
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@genie/ui/components/popover';
import { IconChevronDown } from '@tabler/icons-vue';
import { computed, ref, watch } from 'vue';
import FilterCheck from '@/components/filters/FilterCheck.vue';
import { __ } from '@/i18n';
import { formatNumber } from '@/lib/format';
import type { SortDirection } from '@/lib/table-sort';

/** What a text column filters by (FigureColumn's `filter`). */
export interface ColumnFilterSpec {
    /** The values, plural and lower case: "regions". */
    noun: string;
    /** Each value with the rows that carry it, in the order listed. */
    options: { value: string; count: number }[];
    /** The values shown; none is every row. */
    selected: string[];
    change: (selected: string[]) => void;
}

/**
 * A text column's header menu (hi-fi v1.2 All Outlets, `.filter-col-btn`):
 * the header opens Sort A to Z or Z to A, then its values as checkboxes
 * with how many rows carry each (searchable over eight), "Filtered (n)" and
 * Clear Filter. Each tick applies at once. A filtered header is Beely blue.
 */
const props = defineProps<{
    label: string;
    filter: ColumnFilterSpec;
    /** The column's sort, when it is the one the table is sorted by. */
    sorted: SortDirection | null;
    /** The pinned copy's button stays out of the tab order. */
    pinned?: boolean;
}>();

const emit = defineEmits<{ sort: [direction: SortDirection] }>();

const open = ref(false);
const query = ref('');

watch(open, (opened) => {
    if (opened) {
        query.value = '';
    }
});

/** Over eight values, a search box (the prototype's rule). */
const searchable = computed(() => props.filter.options.length > 8);

const shown = computed(() => {
    const words = query.value.trim().toLowerCase();

    return words
        ? props.filter.options.filter((option) =>
              option.value.toLowerCase().includes(words),
          )
        : props.filter.options;
});

const filtered = computed(() => props.filter.selected.length > 0);

function toggle(value: string) {
    const selected = props.filter.selected;

    props.filter.change(
        selected.includes(value)
            ? selected.filter((chosen) => chosen !== value)
            : [...selected, value],
    );
}

function sort(direction: SortDirection) {
    emit('sort', direction);
    open.value = false;
}
</script>

<template>
    <Popover v-model:open="open">
        <PopoverTrigger as-child>
            <button
                type="button"
                class="data-tbl-filter"
                :class="{
                    'is-filtered': filtered,
                    'is-sorted': sorted !== null,
                }"
                :tabindex="pinned ? -1 : undefined"
            >
                {{ label }}
                <IconChevronDown aria-hidden="true" />
            </button>
        </PopoverTrigger>
        <PopoverContent
            align="start"
            :side-offset="6"
            :collision-padding="12"
            class="filter-pop filter-dim col-filter"
            :aria-label="label"
        >
            <div class="col-filter-h">
                {{ __('Sort :column', { column: label }) }}
            </div>
            <div class="col-filter-sorts">
                <button
                    type="button"
                    class="filter-opt"
                    :class="{ 'is-sel': sorted === 'asc' }"
                    @click="sort('asc')"
                >
                    {{ __('Sort A to Z') }}
                </button>
                <button
                    type="button"
                    class="filter-opt"
                    :class="{ 'is-sel': sorted === 'desc' }"
                    @click="sort('desc')"
                >
                    {{ __('Sort Z to A') }}
                </button>
            </div>
            <div class="col-filter-h col-filter-h--rule">
                {{ __('Filter by :column', { column: label }) }}
                <span>
                    {{
                        __(':count :noun', {
                            count: formatNumber(filter.options.length),
                            noun: filter.noun,
                        })
                    }}
                </span>
            </div>
            <input
                v-if="searchable"
                v-model="query"
                type="search"
                class="filter-dim-q"
                :placeholder="__('Search :noun', { noun: filter.noun })"
                :aria-label="__('Search :noun', { noun: filter.noun })"
            />
            <div class="filter-dim-list" role="group" :aria-label="label">
                <FilterCheck
                    v-for="option in shown"
                    :key="option.value"
                    :checked="filter.selected.includes(option.value)"
                    @toggle="toggle(option.value)"
                >
                    <span class="filter-chkrow-text">{{ option.value }}</span>
                    <span class="col-filter-n">{{
                        formatNumber(option.count)
                    }}</span>
                </FilterCheck>
                <p v-if="shown.length === 0" class="filter-dim-none">
                    {{ __('Nothing matches “:query”', { query }) }}
                </p>
            </div>
            <div class="filter-dim-foot col-filter-foot">
                <span>{{
                    filtered
                        ? __('Filtered (:count)', {
                              count: formatNumber(filter.selected.length),
                          })
                        : __('Not filtered')
                }}</span>
                <button
                    v-if="filtered"
                    type="button"
                    @click="filter.change([])"
                >
                    {{ __('Clear Filter') }}
                </button>
            </div>
        </PopoverContent>
    </Popover>
</template>
