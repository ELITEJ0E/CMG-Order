<script setup lang="ts">
import { normaliseFilter } from '@genie/ui/components/ledger-table';
import type { LedgerColumn, LedgerFilterValue } from '@genie/ui/components/ledger-table';
import { Popover, PopoverAnchor, PopoverContent, PopoverTrigger } from '@genie/ui/components/popover';
import { IconChevronDown } from '@tabler/icons-vue';
import { computed, ref, useId, useTemplateRef, watch } from 'vue';
import DateField from '@/components/form/DateField.vue';
import HoverTip from '@/components/page/HoverTip.vue';
import { __, formatNumber } from '@/i18n';
import FilterCheck from './FilterCheck.vue';

/**
 * A column's header menu (the design system's `.data-tbl-filter` and `.col-filter`; CDP hi-fi v1.0's column menu):
 * the header opens Sort, then the column's filter. Ticks apply at once, as the design system's; text applies on
 * Enter, and a range on Apply (the prototype draws no range filter). A filtered header is Beely blue. The menu stays
 * in the window, as v1.1's: under the header, above it, or moved over it when neither side has room.
 */
const props = defineProps<{
    column: LedgerColumn<never>;
    value: LedgerFilterValue | undefined;
    /** The column's sort, when the list is sorted by it. */
    sorted: 'asc' | 'desc' | null;
}>();

const emit = defineEmits<{
    sort: [direction: 'asc' | 'desc'];
    filter: [value: LedgerFilterValue | null];
}>();

const open = ref(false);
const query = ref('');
const draft = ref<LedgerFilterValue>({});
const fromId = useId();
const toId = useId();

/**
 * The header, the menu's anchor. The anchor sits outside the HoverTip: the trigger's own, inside it, would bind to the
 * tip's tooltip (the nearest Popper) and leave the menu unplaced, off-screen, on every column with a tip.
 */
const header = useTemplateRef<HTMLButtonElement>('header');

watch(open, (opened) => {
    if (opened) {
        query.value = '';
        draft.value = { ...(props.value ?? {}) };
    }
});

const spec = computed(() => props.column.filter);
const filtered = computed(() => props.value !== undefined);

/** Text columns sort A to Z; numbers and dates low to high. */
const sortWords = computed(() =>
    props.column.align === 'end' || spec.value?.kind === 'range' || spec.value?.kind === 'dates'
        ? { asc: __('Sort low to high'), desc: __('Sort high to low') }
        : { asc: __('Sort A to Z'), desc: __('Sort Z to A') },
);

const options = computed(() => (spec.value?.kind === 'oneOf' ? spec.value.options : []));

/** Over eight values, a search box (the design system's rule). */
const searchable = computed(() => options.value.length > 8);

const shown = computed(() => {
    const words = query.value.trim().toLowerCase();

    return words ? options.value.filter((option) => option.label.toLowerCase().includes(words)) : options.value;
});

/** No value ticked is every row, as the design system's column menus. */
const picked = computed(() => props.value?.oneOf ?? []);

function tick(value: string): void {
    const next = picked.value.includes(value) ? picked.value.filter((one) => one !== value) : [...picked.value, value];

    send({ ...props.value, oneOf: next });
}

function send(value: LedgerFilterValue): void {
    emit('filter', spec.value ? normaliseFilter(spec.value, value) : null);
}

function apply(): void {
    send(draft.value);
    open.value = false;
}

function sort(direction: 'asc' | 'desc'): void {
    emit('sort', direction);
    open.value = false;
}

function clear(): void {
    emit('filter', null);
    open.value = false;
}

const count = computed(() => {
    if (!props.value) {
        return 0;
    }

    return props.value.oneOf?.length ?? 1;
});
</script>

<template>
    <Popover v-model:open="open">
        <PopoverAnchor :reference="header ?? undefined" as-child />
        <HoverTip :tip="column.tip">
            <PopoverTrigger as-child>
                <button
                    ref="header"
                    type="button"
                    class="data-tbl-filter"
                    :class="{ 'is-filtered': filtered, 'is-sorted': sorted !== null }"
                    :aria-label="__(':column: sort and filter', { column: column.label })"
                    :data-test="`column-${column.key}`"
                >
                    <span :class="{ 'data-tbl-tip': column.tip }">{{ column.label }}</span>
                    <IconChevronDown aria-hidden="true" />
                </button>
            </PopoverTrigger>
        </HoverTip>
        <!-- v1.1's menus keep inside the window (shell.js fitBox): above the header when there is room there, else moved
             up over it. -->
        <PopoverContent
            align="start"
            :side-offset="6"
            :collision-padding="12"
            prioritize-position
            class="filter-pop filter-dim col-filter"
            :aria-label="column.label"
            :data-test="`column-menu-${column.key}`"
        >
            <template v-if="column.sortable">
                <div class="col-filter-h">{{ __('Sort :column', { column: column.label }) }}</div>
                <div class="col-filter-sorts">
                    <button type="button" class="filter-opt" :class="{ 'is-sel': sorted === 'asc' }" data-test="sort-asc" @click="sort('asc')">{{ sortWords.asc }}</button>
                    <button type="button" class="filter-opt" :class="{ 'is-sel': sorted === 'desc' }" data-test="sort-desc" @click="sort('desc')">{{ sortWords.desc }}</button>
                </div>
            </template>

            <template v-if="spec">
                <div class="col-filter-h" :class="{ 'col-filter-h--rule': column.sortable }">
                    {{ __('Filter by :column', { column: column.label }) }}
                    <span v-if="spec.kind === 'oneOf'">{{ formatNumber(options.length) }}</span>
                </div>

                <template v-if="spec.kind === 'oneOf'">
                    <input v-if="searchable" v-model="query" type="search" class="filter-dim-q" :placeholder="__('Search')" :aria-label="__('Search')" />
                    <div class="filter-dim-list" role="group" :aria-label="column.label">
                        <FilterCheck v-for="option in shown" :key="option.value" :checked="picked.includes(option.value)" @toggle="tick(option.value)">
                            <span class="filter-chkrow-text">{{ option.label }}</span>
                        </FilterCheck>
                        <p v-if="shown.length === 0" class="filter-dim-none">{{ __('Nothing matches “:query”', { query }) }}</p>
                    </div>
                </template>

                <form v-else class="col-filter-form" @submit.prevent="apply">
                    <input
                        v-if="spec.kind === 'contains'"
                        v-model="draft.contains"
                        type="search"
                        class="filter-dim-q"
                        maxlength="100"
                        :placeholder="spec.placeholder ?? __('Type to filter')"
                        :aria-label="__('Contains')"
                        autofocus
                    />
                    <div v-else-if="spec.kind === 'dates'" class="col-filter-range">
                        <div class="col-filter-field">
                            <label :for="fromId">{{ __('From') }}</label>
                            <DateField :id="fromId" v-model="draft.from" :label="__('From')" class="w-full" data-test="filter-from" />
                        </div>
                        <div class="col-filter-field">
                            <label :for="toId">{{ __('To') }}</label>
                            <DateField :id="toId" v-model="draft.to" :label="__('To')" class="w-full" data-test="filter-to" />
                        </div>
                    </div>
                    <div v-else class="col-filter-range">
                        <label>
                            {{ __('From') }}
                            <input v-model="draft.from" class="filter-dim-q" type="number" :step="spec.kind === 'range' && spec.decimals ? '0.01' : '1'" min="0" />
                        </label>
                        <label>
                            {{ __('To') }}
                            <input v-model="draft.to" class="filter-dim-q" type="number" :step="spec.kind === 'range' && spec.decimals ? '0.01' : '1'" min="0" />
                        </label>
                    </div>
                    <span class="filter-acts">
                        <button type="submit" class="filter-btn filter-btn--primary" data-test="filter-apply">{{ __('Apply') }}</button>
                    </span>
                </form>

                <div class="filter-dim-foot col-filter-foot">
                    <span>{{ filtered ? __('Filtered (:count)', { count: formatNumber(count) }) : __('Not filtered') }}</span>
                    <button v-if="filtered" type="button" data-test="filter-clear" @click="clear">{{ __('Clear Filter') }}</button>
                </div>
            </template>
        </PopoverContent>
    </Popover>
</template>
