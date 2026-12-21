<script setup lang="ts">
import { Sheet, SheetTitle } from '@genie/ui/components/sheet';
import {
    IconAdjustmentsHorizontal,
    IconChevronRight,
    IconX,
} from '@tabler/icons-vue';
import { DialogClose, DialogContent, DialogPortal } from 'reka-ui';
import { nextTick, ref, watch } from 'vue';
import type { Component } from 'vue';
import DimensionPicker from '@/components/filters/DimensionPicker.vue';
import OutletsPicker from '@/components/filters/OutletsPicker.vue';
import { __ } from '@/i18n';
import type { DashboardFilterOption } from '@/types/dashboard';

export type SheetDimensionKey = 'outlets' | 'channels' | 'orderTypes';

/** A dimension as the sheet lists it. */
export interface SheetDimension {
    key: SheetDimensionKey;
    /** Translated: "Channels". */
    name: string;
    icon: Component;
    options: DashboardFilterOption[];
    /** The chosen ids; none is All. */
    modelValue: string[];
    /** What is chosen, without the name: "All", "3 selected". */
    value: string;
}

/**
 * The filter bar's dimensions folded into one pill (hi-fi v1.2 `.u1-fsheet`),
 * where the bar has no room for a pill each (PageFilters): Filters opens a
 * sheet over the whole window, a row a dimension with what is chosen, and a
 * row opens the same checkboxes its pill's popover holds, one row at a time.
 * Each tick applies at once, as in the popovers; Reset puts the sheet's
 * dimensions back to All.
 */
defineProps<{
    dimensions: SheetDimension[];
    /** Any of the sheet's dimensions away from its default. */
    applied: boolean;
}>();

const emit = defineEmits<{
    change: [key: SheetDimensionKey, ids: string[]];
    reset: [];
}>();

const open = ref(false);
const openRow = ref<SheetDimensionKey | null>(null);

watch(open, (isOpen) => {
    if (!isOpen) {
        openRow.value = null;
    }
});

function toggleRow(key: SheetDimensionKey) {
    openRow.value = openRow.value === key ? null : key;
}

/**
 * Shut the open row first: its picker applies what it holds as it goes, so
 * the reset comes after it rather than under it.
 */
async function resetAll() {
    openRow.value = null;
    await nextTick();
    emit('reset');
}

const rowId = (key: SheetDimensionKey) => `filters-sheet-${key}`;
</script>

<template>
    <span
        class="filter-pill filter-fold"
        :class="{ 'is-on': applied, 'is-open': open }"
    >
        <button
            type="button"
            class="filter-pill-trigger"
            aria-haspopup="dialog"
            :aria-expanded="open"
            @click="open = true"
        >
            <IconAdjustmentsHorizontal aria-hidden="true" />
            <span class="filter-pill-label">{{ __('Filters') }}</span>
        </button>
    </span>

    <Sheet v-model:open="open">
        <DialogPortal>
            <DialogContent class="filters-sheet" :aria-describedby="undefined">
                <header class="filters-sheet-head">
                    <SheetTitle class="filters-sheet-title">
                        {{ __('Filters') }}
                    </SheetTitle>
                    <DialogClose class="tb-ibtn" :aria-label="__('Close')">
                        <IconX class="size-4" aria-hidden="true" />
                    </DialogClose>
                </header>

                <div class="filters-sheet-body">
                    <section
                        v-for="dimension in dimensions"
                        :key="dimension.key"
                        class="filters-sheet-row"
                        :class="{ 'is-open': openRow === dimension.key }"
                    >
                        <button
                            type="button"
                            class="filters-sheet-toggle"
                            :aria-expanded="openRow === dimension.key"
                            :aria-controls="rowId(dimension.key)"
                            @click="toggleRow(dimension.key)"
                        >
                            <component
                                :is="dimension.icon"
                                class="filters-sheet-ico"
                                aria-hidden="true"
                            />
                            <span class="filters-sheet-name">
                                {{ dimension.name }}
                            </span>
                            <span class="filters-sheet-value">
                                {{ dimension.value }}
                            </span>
                            <IconChevronRight
                                class="filters-sheet-chev"
                                aria-hidden="true"
                            />
                        </button>
                        <div
                            v-if="openRow === dimension.key"
                            :id="rowId(dimension.key)"
                            class="filters-sheet-picker"
                        >
                            <OutletsPicker
                                v-if="dimension.key === 'outlets'"
                                :options="dimension.options"
                                :model-value="dimension.modelValue"
                                @update:model-value="
                                    emit('change', dimension.key, $event)
                                "
                            />
                            <DimensionPicker
                                v-else
                                :name="dimension.name"
                                :options="dimension.options"
                                :model-value="dimension.modelValue"
                                @update:model-value="
                                    emit('change', dimension.key, $event)
                                "
                            />
                        </div>
                    </section>
                </div>

                <footer class="filters-sheet-foot">
                    <button
                        type="button"
                        class="filters-sheet-reset"
                        :disabled="!applied"
                        @click="resetAll"
                    >
                        {{ __('Reset') }}
                    </button>
                </footer>
            </DialogContent>
        </DialogPortal>
    </Sheet>
</template>
