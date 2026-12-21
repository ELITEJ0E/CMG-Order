<script setup lang="ts">
import { computed, ref } from 'vue';
import { Checkbox } from '../checkbox';
import type { LedgerOption } from './types';

/**
 * The tick-list every column filter and Edit Columns share (the midfi's tablefilter.js): a search box over a list of
 * more than eight, one "Select all" over what the search shows, a running count, and a box eight and a half rows tall
 * so the half-cut last row says there is more.
 */
const SEARCH_AT = 8;

const props = defineProps<{
    options: LedgerOption[];
    labels: { search: string; selectAll: string; selected: (picked: number, of: number) => string; noMatches: string };
}>();

const picked = defineModel<string[]>({ required: true });
const search = ref('');

const shown = computed(() => {
    const term = search.value.trim().toLocaleLowerCase();

    return term === '' ? props.options : props.options.filter((option) => option.label.toLocaleLowerCase().includes(term));
});

const allShown = computed<boolean | 'indeterminate'>(() => {
    const ticked = shown.value.filter((option) => picked.value.includes(option.value)).length;

    return ticked === 0 ? false : ticked === shown.value.length ? true : 'indeterminate';
});

function toggleShown(on: boolean | 'indeterminate'): void {
    const values = shown.value.map((option) => option.value);

    picked.value = on === true
        ? [...picked.value, ...values.filter((value) => !picked.value.includes(value))]
        : picked.value.filter((value) => !values.includes(value));
}

function toggle(value: string, on: boolean | 'indeterminate'): void {
    picked.value = on === true ? [...picked.value, value] : picked.value.filter((one) => one !== value);
}
</script>

<template>
    <div data-slot="ledger-tick-list">
        <input
            v-if="options.length > SEARCH_AT"
            v-model="search"
            type="search"
            class="border-input focus-visible:border-ring focus-visible:ring-ring/50 mx-3 mb-2 block h-8 w-[calc(100%-1.5rem)] rounded-md border bg-transparent px-2 text-sm outline-none focus-visible:ring-3"
            :placeholder="labels.search"
            :aria-label="labels.search"
            autofocus
        >
        <p class="text-muted-foreground mx-3 mb-2 text-xs" aria-live="polite">{{ labels.selected(picked.length, options.length) }}</p>
        <label v-if="shown.length > 0" class="hover:bg-accent flex cursor-pointer items-center gap-2.5 border-b px-3 py-1.5 text-sm font-medium">
            <Checkbox :model-value="allShown" @update:model-value="toggleShown" />
            {{ labels.selectAll }}
        </label>
        <!-- 8.5 rows of 2rem: the half-cut last row says the list scrolls -->
        <ul class="max-h-[17rem] overflow-y-auto" role="list">
            <li v-for="option in shown" :key="option.value">
                <label class="hover:bg-accent flex h-8 cursor-pointer items-center gap-2.5 px-3 text-sm">
                    <Checkbox :model-value="picked.includes(option.value)" @update:model-value="(on) => toggle(option.value, on)" />
                    <span class="truncate" :title="option.label">{{ option.label }}</span>
                </label>
            </li>
        </ul>
        <p v-if="shown.length === 0" class="text-muted-foreground px-3 py-2 text-sm">{{ labels.noMatches }}</p>
    </div>
</template>
