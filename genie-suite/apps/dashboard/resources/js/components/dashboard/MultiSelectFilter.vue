<script setup lang="ts">
import { Checkbox } from '@genie/ui/components/checkbox';
import {
    Select,
    SelectContent,
    SelectGroup,
    SelectItem,
    SelectTrigger,
} from '@genie/ui/components/select';
import { cn } from '@genie/ui/lib/utils';
import { IconChevronDown, IconChevronUp } from '@tabler/icons-vue';
import type { CheckboxCheckedState } from 'reka-ui';
import { computed, ref, watch } from 'vue';
import type { Component } from 'vue';
import {
    hydrateDraftFromApplied,
    isDraftOptionSelected,
    normalizeAppliedSelection,
    parseDraftChange,
    selectAllCheckboxState,
    selectionsEqual,
    toggleSelectAllDraft,
} from '@/lib/multi-select-filter-draft';
import type { DashboardFilterOption } from '@/types/dashboard';

const props = defineProps<{
    options: DashboardFilterOption[];
    modelValue: string[];
    icon: Component;
    allLabel: string;
    nounSingular: string;
    nounPlural: string;
}>();

const emit = defineEmits<{
    'update:modelValue': [string[]];
}>();

const open = ref(false);
const draftSelection = ref<string[]>([]);

const allOptionIds = computed(() => props.options.map((option) => option.id));

const appliedIsFiltered = computed(
    () =>
        props.modelValue.length > 0 &&
        props.modelValue.length < props.options.length,
);

const appliedSelectedCount = computed(() => props.modelValue.length);

const selectAllState = computed(
    (): CheckboxCheckedState =>
        selectAllCheckboxState(draftSelection.value, allOptionIds.value),
);

function hydrateDraftFromAppliedValue(ids: string[]) {
    draftSelection.value = hydrateDraftFromApplied(ids, allOptionIds.value);
}

function isDraftSelected(id: string): boolean {
    return isDraftOptionSelected(id, draftSelection.value);
}

function toggleSelectAll() {
    draftSelection.value = toggleSelectAllDraft(
        draftSelection.value,
        allOptionIds.value,
    );
}

function onDraftChange(value: unknown) {
    draftSelection.value = parseDraftChange(value);
}

function applyDraft() {
    const next = normalizeAppliedSelection(
        draftSelection.value,
        props.options.length,
    );
    const applied = normalizeAppliedSelection(
        props.modelValue,
        props.options.length,
    );

    if (!selectionsEqual(next, applied)) {
        emit('update:modelValue', next);
    }
}

function onOpenChange(isOpen: boolean) {
    if (isOpen) {
        hydrateDraftFromAppliedValue(props.modelValue);
        open.value = true;

        return;
    }

    applyDraft();
    open.value = false;
}

watch(
    () => props.modelValue,
    (value) => {
        if (!open.value) {
            hydrateDraftFromAppliedValue(value);
        }
    },
    { immediate: true },
);
</script>

<template>
    <Select
        multiple
        :open="open"
        :model-value="draftSelection"
        @update:open="onOpenChange"
        @update:model-value="onDraftChange"
    >
        <SelectTrigger
            :aria-label="allLabel"
            :class="
                cn(
                    'fpill [&_svg.opacity-50]:hidden',
                    appliedIsFiltered && 'is-filtered',
                )
            "
        >
            <span class="fico">
                <component :is="icon" aria-hidden="true" />
            </span>
            <b v-if="appliedIsFiltered">
                {{ appliedSelectedCount }} {{ nounPlural }}
            </b>
            <b v-else>{{ allLabel }}</b>
            <IconChevronUp v-if="open" class="fchv" aria-hidden="true" />
            <IconChevronDown v-else class="fchv" aria-hidden="true" />
        </SelectTrigger>

        <SelectContent
            data-dashboard-popover
            align="start"
            :side-offset="8"
            class="fmenu w-[16rem] p-0 **:data-[slot=select-viewport]:p-0!"
        >
            <button
                type="button"
                class="fmenu-all"
                @pointerdown.prevent
                @click="toggleSelectAll"
            >
                <Checkbox
                    :model-value="selectAllState"
                    class="pointer-events-none [&_svg]:text-primary-foreground!"
                />
                <span class="font-semibold text-text-navy">Select all</span>
            </button>

            <SelectGroup class="p-1">
                <SelectItem
                    v-for="option in options"
                    :key="option.id"
                    :value="option.id"
                    class="gap-3 rounded-md px-4 py-2 pr-4 text-text-navy focus:bg-brand-hover focus:text-text-navy data-[state=checked]:bg-transparent [&>span:first-child]:hidden"
                >
                    <span class="flex items-center gap-3">
                        <Checkbox
                            :model-value="isDraftSelected(option.id)"
                            class="pointer-events-none [&_svg]:text-primary-foreground!"
                        />
                        <span>{{ option.label }}</span>
                    </span>
                </SelectItem>
            </SelectGroup>
        </SelectContent>
    </Select>
</template>
