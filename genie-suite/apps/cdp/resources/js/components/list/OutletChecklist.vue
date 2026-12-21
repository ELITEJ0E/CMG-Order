<script setup lang="ts">
import { IconPlus } from '@tabler/icons-vue';
import { computed, ref } from 'vue';
import FilterCheck from '@/components/list/FilterCheck.vue';
import { __, formatNumber } from '@/i18n';

/**
 * The outlets popover's body (CDP prototype v1.1 `outlet-filter.html`, `kit-fields.js` `renderOutletPicker`): Select
 * All (ticked, part ticked or empty) with the caller's actions beside it, a search, the outlets as given, and the count
 * with Done at its foot. An analytics page's Outlets filter and the voucher builder's Outlets picker draw it in their
 * popovers; each says what a pick does. The CDP knows no regions, so the list is flat. With `allowNew`, a search no
 * outlet is offers "Use “…”", to add an outlet no order has carried yet.
 */
const props = withDefaults(
    defineProps<{
        options: { id: string; name: string }[];
        picked: string[];
        /** Select All's and the count's `data-test` start with this. */
        testId?: string;
        /** Each outlet's `data-test` is this and its ID. */
        rowTestId?: string;
        /** Offer "Use “…”" for a search no outlet's ID or name is: an outlet no order has carried yet. */
        allowNew?: boolean;
    }>(),
    { testId: 'outlets', rowTestId: 'outlet', allowNew: false },
);

const emit = defineEmits<{
    /** The outlets ticked now, in the list's order. */
    pick: [ids: string[]];
    /** An outlet ID typed in the search, to add (`allowNew`). */
    add: [id: string];
    done: [];
}>();

const query = ref('');

const all = computed(() => props.options.map((option) => option.id));

const shown = computed(() => {
    const words = query.value.trim().toLocaleLowerCase();

    return words === '' ? props.options : props.options.filter((option) => option.name.toLocaleLowerCase().includes(words) || option.id.toLocaleLowerCase().includes(words));
});

/** The search as typed, to add as an outlet ID, when no outlet's ID or name is it already. */
const typed = computed(() => {
    const words = query.value.trim();

    return props.allowNew && words !== '' && !props.options.some((option) => option.id === words || option.name === words) ? words : null;
});

function add(id: string): void {
    query.value = '';
    emit('add', id);
}

const allChecked = computed<boolean | 'mixed'>(() => (all.value.length > 0 && all.value.every((id) => props.picked.includes(id)) ? true : props.picked.length === 0 ? false : 'mixed'));

function pick(ids: string[]): void {
    emit('pick', all.value.filter((id) => ids.includes(id)));
}

function tick(id: string): void {
    pick(props.picked.includes(id) ? props.picked.filter((one) => one !== id) : [...props.picked, id]);
}
</script>

<template>
    <div class="filter-dim-head">
        <FilterCheck class="filter-chkrow--all" :checked="allChecked" :data-test="`${testId}-all`" @toggle="pick(allChecked === true ? [] : all)">
            {{ __('Select All') }}
        </FilterCheck>
        <span class="filter-dim-acts"><slot name="actions" /></span>
    </div>
    <input v-model="query" type="search" class="filter-dim-q" :placeholder="__('Search for outlet')" :aria-label="__('Search for outlet')" autocomplete="off" />
    <div class="filter-dim-list" role="group" :aria-label="__('Outlets')">
        <FilterCheck v-for="option in shown" :key="option.id" :checked="picked.includes(option.id)" :data-test="`${rowTestId}-${option.id}`" @toggle="tick(option.id)">
            <span class="filter-chkrow-text">{{ option.name }}</span>
        </FilterCheck>
        <button v-if="typed !== null" type="button" class="filter-chkrow" :data-test="`${rowTestId}-new`" @click="add(typed)">
            <span class="dd-new" aria-hidden="true"><IconPlus /></span>
            <span class="filter-chkrow-text">{{ __('Use “:value”', { value: typed }) }}</span>
        </button>
        <p v-if="shown.length === 0 && typed === null" class="filter-dim-none">{{ __('No outlets match “:query”', { query: query.trim() }) }}</p>
    </div>
    <div class="filter-dim-foot outlet-pick-foot">
        <span :data-test="`${testId}-count`"
            ><slot name="count">{{ __(':count of :total selected', { count: formatNumber(picked.length), total: formatNumber(all.length) }) }}</slot></span
        >
        <button type="button" class="outlet-pick-done" @click="emit('done')">{{ __('Done') }}</button>
    </div>
</template>
