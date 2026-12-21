<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { IconSearch, IconX } from '@tabler/icons-vue';
import { useEventListener, watchDebounced } from '@vueuse/core';
import { DialogContent, DialogOverlay, DialogPortal, DialogRoot, DialogTitle } from 'reka-ui';
import { computed, nextTick, onBeforeUnmount, ref, useId, useTemplateRef, watch } from 'vue';
import { xsrfToken } from '@/http';
import { __ } from '@/i18n';
import { groupHeading, highlight, SEARCH_MIN_LENGTH, searchGroups } from '@/search';
import type { SearchGroupFound, SearchItem, SearchPage } from '@/search';

/**
 * The top bar's Search (prototype v1.1 Option A, `gsearch-btn` and `#gspal`, `wireSearch`): a 26px pill opens a
 * centred palette over a scrim. `/` outside a field and Cmd/Ctrl+K open it from anywhere. The field is a combobox over
 * the results' listbox: ↑ and ↓ move, Enter opens, the pointer selects what it is over, Esc closes. Pages are found here
 * from the menu's own list; the records come from `GET /search`, a moment after typing stops, an older answer dropped.
 * With words in it the field has a grey × that empties it and keeps the focus (v1.1 `cdpSearchClear`, out of the Tab
 * order as there: Esc's own first press is the palette's).
 */
const props = defineProps<{
    pages: SearchPage[];
    /** The pill's word gives way to the icon and `/` (under 1280px, and beside the notifications). */
    compact?: boolean;
}>();

const open = ref(false);
const words = ref('');
const found = ref<SearchGroupFound[]>([]);
/** The words `found` answers; until the server answers the latest, the records shown are the last answer's. */
const foundFor = ref('');
const loading = ref(false);
const selected = ref(0);
const field = useTemplateRef<HTMLInputElement>('field');
const listId = useId();
let request: AbortController | null = null;

const groups = computed(() => searchGroups(words.value, props.pages, foundFor.value === words.value.trim() ? found.value : []));

/** The rows in reading order, each with its place for `aria-activedescendant`. */
const rows = computed(() => groups.value.flatMap((group) => group.items));

function rowIndex(item: SearchItem): number {
    return rows.value.indexOf(item);
}

function optionId(index: number): string {
    return `${listId}-o${index}`;
}

const activeId = computed(() => (rows.value[selected.value] ? optionId(selected.value) : undefined));
const shown = computed(() => words.value.trim() !== '');
const empty = computed(() => shown.value && rows.value.length === 0 && !loading.value);

watch(rows, () => {
    selected.value = 0;
});

watchDebounced(
    words,
    async (next) => {
        const query = next.trim();
        request?.abort();

        if (query.length < SEARCH_MIN_LENGTH) {
            found.value = [];
            foundFor.value = query;
            loading.value = false;

            return;
        }

        request = new AbortController();
        loading.value = true;

        try {
            const response = await fetch(`/search?q=${encodeURIComponent(query)}`, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': xsrfToken() },
                credentials: 'same-origin',
                signal: request.signal,
            });

            if (response.ok) {
                found.value = ((await response.json()) as { groups: SearchGroupFound[] }).groups;
                foundFor.value = query;
            }

            loading.value = false;
        } catch (error) {
            // An aborted request gives way to the newer one; a failed one leaves the pages alone.
            if (!(error instanceof DOMException && error.name === 'AbortError')) {
                found.value = [];
                foundFor.value = query;
                loading.value = false;
            }
        }
    },
    { debounce: 150 },
);

// While a request runs, the words typed since are not yet answered.
watch(words, (next) => {
    if (next.trim().length >= SEARCH_MIN_LENGTH && next.trim() !== foundFor.value) {
        loading.value = true;
    }
});

function setOpen(next: boolean): void {
    open.value = next;

    if (!next) {
        request?.abort();
        words.value = '';
        found.value = [];
        foundFor.value = '';
        loading.value = false;
    }
}

function go(item: SearchItem | undefined): void {
    if (!item) {
        return;
    }

    setOpen(false);
    router.visit(item.href);
}

function move(step: number): void {
    if (rows.value.length === 0) {
        return;
    }

    selected.value = (selected.value + step + rows.value.length) % rows.value.length;
    void nextTick(() => document.getElementById(optionId(selected.value))?.scrollIntoView({ block: 'nearest' }));
}

function onKeydown(event: KeyboardEvent): void {
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        move(event.key === 'ArrowDown' ? 1 : -1);
    } else if (event.key === 'Enter' && !event.isComposing) {
        event.preventDefault();
        go(rows.value[selected.value]);
    }
}

// "/" anywhere outside a field, or Cmd/Ctrl+K anywhere (prototype `wireSearch`).
useEventListener(document, 'keydown', (event: KeyboardEvent) => {
    const target = event.target instanceof HTMLElement ? event.target : null;
    const typing = target !== null && (['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName) || target.isContentEditable);
    const slash = event.key === '/' && !typing && !event.metaKey && !event.ctrlKey && !event.altKey;
    const commandK = (event.metaKey || event.ctrlKey) && (event.key === 'k' || event.key === 'K');

    // Not over a dialog the page opened: Esc and its keys are that dialog's.
    const inDialog = target?.closest('[role="dialog"], [role="alertdialog"]') != null && !open.value;

    if ((slash || commandK) && !event.defaultPrevented && !inDialog) {
        event.preventDefault();
        setOpen(true);
    }
});

/** The ×: the field empties and keeps the focus. */
function clearWords(): void {
    words.value = '';
    field.value?.focus();
}

function focusField(event: Event): void {
    event.preventDefault();
    field.value?.focus();
}

onBeforeUnmount(() => request?.abort());
</script>

<template>
    <button
        type="button"
        class="gsearch-btn"
        :aria-label="__('Search')"
        aria-haspopup="dialog"
        :aria-expanded="open"
        :title="__('Search')"
        data-test="search-button"
        @click="setOpen(true)"
    >
        <IconSearch class="size-[14px] shrink-0" aria-hidden="true" />
        <span class="max-[1279px]:hidden" :class="{ hidden: compact }" aria-hidden="true" data-test="search-button-word">{{ __('Search') }}</span>
        <kbd class="gs-key" aria-hidden="true">/</kbd>
    </button>

    <DialogRoot :open="open" @update:open="setOpen">
        <DialogPortal>
            <DialogOverlay class="fixed inset-0 z-[200] bg-[rgba(17,17,24,0.34)]" />
            <DialogContent class="gspal-box" :aria-describedby="undefined" data-test="search-palette" @open-auto-focus="focusField">
                <DialogTitle class="sr-only">{{ __('Search') }}</DialogTitle>
                <div class="gspal-in">
                    <IconSearch class="size-4 shrink-0 text-(--ink3)" aria-hidden="true" />
                    <input
                        ref="field"
                        v-model="words"
                        type="search"
                        role="combobox"
                        :aria-expanded="shown"
                        :aria-controls="listId"
                        aria-autocomplete="list"
                        :aria-activedescendant="activeId"
                        :aria-label="__('Search')"
                        :placeholder="__('Search members, orders, segments, pages')"
                        autocomplete="off"
                        spellcheck="false"
                        data-test="search-field"
                        @keydown="onKeydown"
                    />
                    <button
                        v-if="words"
                        type="button"
                        class="gspal-clear"
                        tabindex="-1"
                        :aria-label="__('Clear the search')"
                        data-test="search-clear"
                        @mousedown.prevent
                        @click="clearWords"
                    >
                        <IconX :stroke-width="2.5" aria-hidden="true" />
                    </button>
                    <kbd class="gs-key" aria-hidden="true">esc</kbd>
                </div>
                <div v-show="shown" :id="listId" class="gsres" role="listbox" :aria-label="__('Search results')" :aria-busy="loading" data-test="search-results">
                    <div v-for="group in groups" :key="group.key" role="group" :aria-label="group.name" :data-test="`search-group-${group.key}`">
                        <div class="gs-grp" aria-hidden="true">{{ groupHeading(group) }}</div>
                        <a
                            v-for="item in group.items"
                            :id="optionId(rowIndex(item))"
                            :key="item.key"
                            class="gs-item"
                            role="option"
                            :href="item.href"
                            :aria-selected="rowIndex(item) === selected"
                            tabindex="-1"
                            data-test="search-option"
                            @mousedown.prevent
                            @mousemove="selected = rowIndex(item)"
                            @click.prevent="go(item)"
                        >
                            <span v-if="'initials' in item.mark" class="id-tile id-tile--grey gs-initials" aria-hidden="true">{{ item.mark.initials }}</span>
                            <span v-else-if="'tile' in item.mark" class="id-tile" :class="`id-tile--${item.mark.tile}`" aria-hidden="true"><component :is="item.mark.icon" /></span>
                            <component :is="item.mark.icon" v-else class="gs-ric" aria-hidden="true" />
                            <span class="gs-t"
                                >{{ highlight(item.title, words).before }}<mark>{{ highlight(item.title, words).match }}</mark
                                >{{ highlight(item.title, words).after }}</span
                            >
                            <span class="gs-s"
                                >{{ highlight(item.sub, words).before }}<mark>{{ highlight(item.sub, words).match }}</mark
                                >{{ highlight(item.sub, words).after }}</span
                            >
                        </a>
                    </div>
                    <div v-if="empty" class="gs-empty" data-test="search-empty">{{ __('No results for “:words”', { words: words.trim() }) }}</div>
                    <div v-else-if="rows.length === 0" class="gs-empty" aria-live="polite">{{ __('Searching…') }}</div>
                </div>
            </DialogContent>
        </DialogPortal>
    </DialogRoot>
</template>
