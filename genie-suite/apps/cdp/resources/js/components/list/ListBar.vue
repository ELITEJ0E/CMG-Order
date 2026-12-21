<script setup lang="ts">
import { IconX } from '@tabler/icons-vue';
import { __ } from '@/i18n';
import ListSearch from './ListSearch.vue';

/**
 * A list's toolbar (prototype v1.1 `.tl-bar`), under its tabs: the search and, while the list is searched or filtered,
 * Clear Filters at the left; at the right the count ("Showing 3 of 27 vouchers") and then the list's own controls,
 * such as Export and Edit Columns. The count sits here, not in the card's head (v1.1 `shell.js` `moveCount`), so the
 * head holds only the title, its buttons and the caption. All Members keeps its count in its head, as v1.1 does.
 *
 * A list opened in a named view (All Campaigns' `?view=roi`) names it after Clear Filters, "View: Overall ROI", with
 * an × that clears it back to the plain list (v1.1 `tablefilter.js` `.tl-view`).
 *
 * On a phone the right-hand group goes under the search as one group at the right, the controls kept together and
 * going under the count only when both do not fit; the search keeps a width its words can be read in.
 */
defineProps<{
    /** The words the list is searched by. */
    search: string;
    placeholder: string;
    /** What the list shows of what it holds, already translated: "Showing 3 of 27 vouchers". */
    count: string;
    /** Whether a search or a filter narrows the list, which shows Clear Filters. */
    filtered: boolean;
    /** The named view the list is in, already translated, or none. */
    view?: string | null;
}>();

const emit = defineEmits<{ 'update:search': [words: string]; clear: []; 'clear-view': [] }>();

defineSlots<{
    /** The list's own controls after the count: Export, Edit Columns. */
    default?: () => unknown;
}>();
</script>

<template>
    <div class="wt-bar list-bar">
        <ListSearch :model-value="search" :placeholder="placeholder" @update:model-value="(words: string) => emit('update:search', words)" />
        <button v-if="filtered" type="button" class="wt-clear" data-test="clear-filters" @click="emit('clear')">{{ __('Clear Filters') }}</button>
        <span v-if="view" class="list-view" data-test="list-view">
            <span>{{ __('View:') }} <b>{{ view }}</b></span>
            <button type="button" class="list-view-x" :aria-label="__('Clear view')" :title="__('Clear view')" data-test="clear-view" @click="emit('clear-view')"><IconX aria-hidden="true" /></button>
        </span>
        <div class="wt-acts">
            <span class="wt-count" aria-live="polite" data-test="result-count">{{ count }}</span>
            <div v-if="$slots.default" class="list-bar-ctrls">
                <slot />
            </div>
        </div>
    </div>
</template>
