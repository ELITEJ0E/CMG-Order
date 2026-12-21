<script setup lang="ts" generic="T extends string | number">
import { IconCheck, IconPlus, IconSearch, IconX } from '@tabler/icons-vue';
import { ListboxContent, ListboxFilter, ListboxGroup, ListboxGroupLabel, ListboxItem, ListboxRoot, PopoverClose, PopoverContent, PopoverPortal, PopoverRoot, PopoverTrigger } from 'reka-ui';
import { computed, ref, watch } from 'vue';
import { __, formatNumber } from '@/i18n';
import type { DropdownOption } from './types';

/**
 * Some of many choices as tags (CDP prototype v1.1 `kit-fields.js` `renderTagCombobox`): a small button opens a list to
 * search and tick, each choice with its line under it, the count chosen and Done at its foot; the choices show as tags
 * under the button, each with its own remove. On reka-ui's popover and listbox, as the Dropdown, so the keyboard works
 * the same. The model keeps the choices in the order they were made. Options with a `group` sit under its heading, as
 * v1.1's item picker lists items under their category (`renderItemPicker`), and the search matches the heading too;
 * those with none come first, with no heading. With `allowNew`, a search no option is offers "Use “…”" to add it as
 * typed, for a value the list doesn't carry yet; one chosen so is listed with the options, ticked, to untick.
 */
const props = withDefaults(
    defineProps<{
        options: DropdownOption<T>[];
        /** The button's words, e.g. "Add a Segment". */
        buttonLabel: string;
        searchPlaceholder: string;
        /** Names the list for assistive tech. */
        ariaLabel: string;
        invalid?: boolean;
        /** The button's `data-test`; each option's and tag's is this and its value. */
        testId?: string;
        /** Offer "Use “…”" for a search no option's value or label is (string values only). */
        allowNew?: boolean;
    }>(),
    { invalid: false, testId: undefined, allowNew: false },
);

const model = defineModel<T[]>({ required: true });

const open = ref(false);
const search = ref('');

watch(open, (isOpen) => {
    if (!isOpen) {
        search.value = '';
    }
});

/** The options, then any value chosen that they don't hold (one added as typed), by its value. */
const listed = computed<DropdownOption<T>[]>(() => [
    ...props.options,
    ...model.value.filter((value) => !props.options.some((option) => option.value === value)).map((value) => ({ value, label: String(value) })),
]);

/** The options the search leaves: those with no heading first, then under each heading in the order it first appears. */
const groups = computed(() => {
    const words = search.value.trim().toLowerCase();
    const shown = words === '' ? listed.value : listed.value.filter((option) => `${option.label} ${option.group ?? ''}`.toLowerCase().includes(words));
    const byGroup = new Map<string, DropdownOption<T>[]>();

    for (const option of shown) {
        const group = option.group ?? '';
        byGroup.set(group, [...(byGroup.get(group) ?? []), option]);
    }

    return [...byGroup].sort(([a], [b]) => Number(a !== '') - Number(b !== '')).map(([heading, options]) => ({ heading, options }));
});

/** The search as typed, to add as it is, when no option's value or label is it already. */
const typed = computed(() => {
    const words = search.value.trim();

    return props.allowNew && words !== '' && !listed.value.some((option) => [String(option.value), option.label].some((text) => text.toLowerCase() === words.toLowerCase())) ? (words as T) : null;
});

/** The tags, in the order chosen; one no longer offered still shows, by its value. */
const tags = computed(() => model.value.map((value) => ({ value, label: props.options.find((option) => option.value === value)?.label ?? String(value) })));

function choose(value: unknown): void {
    const picked = value as T[];
    // Kept in the order chosen: those still picked, then the new one.
    const added = picked.filter((each) => !model.value.includes(each));
    model.value = [...model.value.filter((each) => picked.includes(each)), ...added];

    // One added as typed now shows in the list, ticked.
    if (typed.value !== null && added.includes(typed.value)) {
        search.value = '';
    }
}

function remove(value: T): void {
    model.value = model.value.filter((each) => each !== value);
}
</script>

<template>
    <div class="cbox-wrap">
        <div class="cbox-head">
            <PopoverRoot v-model:open="open">
                <PopoverTrigger
                    type="button"
                    class="page-btn page-btn--sec page-btn--sm"
                    :class="{ 'is-bad': invalid }"
                    :aria-invalid="invalid || undefined"
                    :data-test="testId"
                    @keydown.down.prevent="open = true"
                >
                    <IconPlus :size="14" aria-hidden="true" /><span>{{ buttonLabel }}</span>
                </PopoverTrigger>
                <PopoverPortal>
                    <PopoverContent align="start" :side-offset="6" :collision-padding="12" class="filter-pop dd-pop cbox-pop" :aria-label="ariaLabel">
                        <ListboxRoot :model-value="model" multiple highlight-on-hover class="dd-box" @update:model-value="choose">
                            <div class="dd-search">
                                <IconSearch aria-hidden="true" />
                                <ListboxFilter v-model="search" auto-focus :placeholder="searchPlaceholder" :aria-label="searchPlaceholder" />
                            </div>
                            <ListboxContent class="dd-list">
                                <template v-for="group in groups" :key="group.heading">
                                    <component :is="group.heading ? ListboxGroup : 'div'">
                                        <ListboxGroupLabel v-if="group.heading" class="dd-grp">{{ group.heading }}</ListboxGroupLabel>
                                        <ListboxItem
                                            v-for="option in group.options"
                                            :key="option.value"
                                            :value="option.value"
                                            :disabled="option.disabled"
                                            class="dd-opt"
                                            :data-test="testId ? `${testId}-${option.value}` : undefined"
                                        >
                                            <span class="dd-chk" aria-hidden="true"><IconCheck /></span>
                                            <span class="dd-opt-l">{{ option.label }}</span>
                                            <small v-if="option.sub" class="cbox-sub num">{{ option.sub }}</small>
                                        </ListboxItem>
                                    </component>
                                </template>
                                <ListboxItem v-if="typed !== null" :value="typed" class="dd-opt" :data-test="testId ? `${testId}-new` : undefined">
                                    <span class="dd-new" aria-hidden="true"><IconPlus /></span>
                                    <span class="dd-opt-l">{{ __('Use “:value”', { value: String(typed) }) }}</span>
                                </ListboxItem>
                                <p v-if="groups.length === 0 && typed === null" class="dd-empty">{{ options.length === 0 ? __('Nothing to choose yet') : __('No match') }}</p>
                            </ListboxContent>
                        </ListboxRoot>
                        <div class="cbox-foot">
                            <span>{{ __(':count of :total selected', { count: formatNumber(model.length), total: formatNumber(listed.length) }) }}</span>
                            <PopoverClose class="cbox-done">{{ __('Done') }}</PopoverClose>
                        </div>
                    </PopoverContent>
                </PopoverPortal>
            </PopoverRoot>
            <span v-if="model.length" class="cbox-count">{{ __(':count selected', { count: formatNumber(model.length) }) }}</span>
        </div>
        <div v-if="tags.length" class="tag-tray">
            <span v-for="tag in tags" :key="tag.value" class="tag-pill" :data-test="testId ? `${testId}-tag-${tag.value}` : undefined">
                <span>{{ tag.label }}</span>
                <button type="button" class="tag-x" :title="__('Remove :name', { name: tag.label })" :aria-label="__('Remove :name', { name: tag.label })" @click="remove(tag.value)">
                    <IconX :size="12" aria-hidden="true" />
                </button>
            </span>
        </div>
    </div>
</template>
