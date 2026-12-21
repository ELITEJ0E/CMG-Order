<script setup lang="ts" generic="T extends string | number">
import { IconCheck, IconChevronDown, IconPlus, IconSearch } from '@tabler/icons-vue';
import {
    ListboxContent,
    ListboxFilter,
    ListboxGroup,
    ListboxGroupLabel,
    ListboxItem,
    ListboxRoot,
    PopoverContent,
    PopoverPortal,
    PopoverRoot,
    PopoverTrigger,
} from 'reka-ui';
import {  computed, ref, watch } from 'vue';
import type {Component} from 'vue';
import { __ } from '@/i18n';
import type { DropdownOption } from './types';

/**
 * A form kit dropdown (the Pattern Kit's `renderDropdown`, `.dd-*`): a field-high trigger that opens a list under it,
 * grouped under headings when the options say so, with a search box when there are many. One choice closes it; with
 * `multiple`, each choice ticks a box and the list stays open. On reka-ui's popover and listbox, so the keyboard works
 * as in any select: the down arrow to open it, arrows to move, Enter to choose, Escape to close, typing in the
 * search to narrow, which matches a heading too. With `allowNew` (one string choice, searchable), a search no option is
 * offers "Use “…”" to choose it as typed, as the TagCombobox does; one chosen so shows as the choice.
 */
// The root is reka-ui's renderless popover, so a class or attribute given to the Dropdown goes on its trigger.
defineOptions({ inheritAttrs: false });

const props = withDefaults(
    defineProps<{
        options: DropdownOption<T>[];
        ariaLabel: string;
        placeholder?: string;
        searchable?: boolean;
        multiple?: boolean;
        disabled?: boolean;
        invalid?: boolean;
        id?: string;
        testId?: string;
        /** An icon before the choice, as a time's clock (the kit's `icon`). */
        icon?: Component;
        /** The search box's words; "Search" unless said. */
        searchPlaceholder?: string;
        /** Offer "Use “…”" for a search no option's value or label is (one string choice only). */
        allowNew?: boolean;
    }>(),
    {
        placeholder: '',
        searchable: false,
        multiple: false,
        disabled: false,
        invalid: false,
        id: undefined,
        testId: undefined,
        icon: undefined,
        searchPlaceholder: undefined,
        allowNew: false,
    },
);

const model = defineModel<T | T[]>({ required: true });

const open = ref(false);
const search = ref('');

watch(open, (isOpen) => {
    if (!isOpen) {
        search.value = '';
    }
});

const chosen = computed<T[]>(() => (Array.isArray(model.value) ? model.value : [model.value]));

/** The options, then a choice made as typed that they don't hold (`allowNew`), by its value. */
const listed = computed<DropdownOption<T>[]>(() => [
    ...props.options,
    ...(props.allowNew ? chosen.value.filter((value) => value !== '' && value !== null && !props.options.some((option) => option.value === value)).map((value) => ({ value, label: String(value) })) : []),
]);

const label = computed(() =>
    listed.value
        .filter((option) => chosen.value.includes(option.value))
        .map((option) => option.label)
        .join(', '),
);

/** The options the search leaves, under their headings in the order they first appear. */
const groups = computed(() => {
    const words = search.value.trim().toLowerCase();
    const shown = words === '' ? listed.value : listed.value.filter((option) => `${option.label} ${option.group ?? ''}`.toLowerCase().includes(words));
    const byGroup = new Map<string, DropdownOption<T>[]>();

    for (const option of shown) {
        const group = option.group ?? '';
        byGroup.set(group, [...(byGroup.get(group) ?? []), option]);
    }

    return [...byGroup].map(([heading, options]) => ({ heading, options }));
});

/** The search as typed, to choose as it is, when no option's value or label is it already. */
const typed = computed(() => {
    const words = search.value.trim();

    return props.allowNew && words !== '' && !listed.value.some((option) => [String(option.value), option.label].some((text) => text.toLowerCase() === words.toLowerCase())) ? (words as T) : null;
});

function choose(value: unknown): void {
    if (props.multiple) {
        model.value = value as T[];

        return;
    }

    // Choosing the chosen one again closes the list and keeps it.
    if (value !== undefined && value !== null) {
        model.value = value as T;
    }

    open.value = false;
}
</script>

<template>
    <PopoverRoot v-model:open="open">
        <PopoverTrigger
            v-bind="$attrs"
            :id="id"
            type="button"
            class="dd-trig"
            :class="{ 'is-bad': invalid }"
            :disabled="disabled"
            :aria-label="`${ariaLabel}: ${label || placeholder}`"
            :aria-invalid="invalid || undefined"
            :data-test="testId"
            @keydown.down.prevent="open = true"
        >
            <component :is="icon" v-if="icon" class="dd-trig-ic" aria-hidden="true" />
            <span class="dd-trig-l" :class="{ 'is-ph': !label }" :title="label || undefined">{{ label || placeholder }}</span>
            <IconChevronDown class="dd-trig-chev" aria-hidden="true" />
        </PopoverTrigger>
        <PopoverPortal>
            <PopoverContent align="start" :side-offset="6" :collision-padding="12" class="filter-pop dd-pop" :aria-label="ariaLabel">
                <ListboxRoot :model-value="model" :multiple="multiple" highlight-on-hover class="dd-box" @update:model-value="choose">
                    <div v-if="searchable" class="dd-search">
                        <IconSearch aria-hidden="true" />
                        <ListboxFilter v-model="search" auto-focus :placeholder="searchPlaceholder ?? __('Search')" :aria-label="__('Search :name', { name: ariaLabel })" />
                    </div>
                    <ListboxContent class="dd-list">
                        <template v-for="group in groups" :key="group.heading">
                            <ListboxGroup v-if="group.heading">
                                <ListboxGroupLabel class="dd-grp">{{ group.heading }}</ListboxGroupLabel>
                                <ListboxItem
                                    v-for="option in group.options"
                                    :key="option.value"
                                    :value="option.value"
                                    :disabled="option.disabled"
                                    class="dd-opt"
                                    :data-test="testId ? `${testId}-${option.value}` : undefined"
                                >
                                    <span v-if="multiple" class="dd-chk" aria-hidden="true"><IconCheck /></span>
                                    <span class="dd-opt-l">{{ option.label }}<small v-if="option.sub" class="dd-opt-sub">{{ option.sub }}</small></span>
                                    <IconCheck v-if="!multiple" class="dd-opt-tick" aria-hidden="true" />
                                </ListboxItem>
                            </ListboxGroup>
                            <template v-else>
                                <ListboxItem
                                    v-for="option in group.options"
                                    :key="option.value"
                                    :value="option.value"
                                    :disabled="option.disabled"
                                    class="dd-opt"
                                    :data-test="testId ? `${testId}-${option.value}` : undefined"
                                >
                                    <span v-if="multiple" class="dd-chk" aria-hidden="true"><IconCheck /></span>
                                    <span class="dd-opt-l">{{ option.label }}<small v-if="option.sub" class="dd-opt-sub">{{ option.sub }}</small></span>
                                    <IconCheck v-if="!multiple" class="dd-opt-tick" aria-hidden="true" />
                                </ListboxItem>
                            </template>
                        </template>
                        <ListboxItem v-if="typed !== null" :value="typed" class="dd-opt" :data-test="testId ? `${testId}-new` : undefined">
                            <span class="dd-new" aria-hidden="true"><IconPlus /></span>
                            <span class="dd-opt-l">{{ __('Use “:value”', { value: String(typed) }) }}</span>
                        </ListboxItem>
                        <p v-if="groups.length === 0 && typed === null" class="dd-empty">{{ options.length === 0 ? __('Nothing to choose yet') : __('No match') }}</p>
                    </ListboxContent>
                </ListboxRoot>
            </PopoverContent>
        </PopoverPortal>
    </PopoverRoot>
</template>
