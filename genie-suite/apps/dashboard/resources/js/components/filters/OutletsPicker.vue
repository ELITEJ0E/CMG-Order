<script setup lang="ts">
import { IconChevronRight, IconSearch, IconX } from '@tabler/icons-vue';
import { computed, ref, toRef, useTemplateRef } from 'vue';
import FilterCheck from '@/components/filters/FilterCheck.vue';
import { useLiveSelection } from '@/composables/useLiveSelection';
import { __ } from '@/i18n';
import { groupChecked, outletSections } from '@/lib/filter-pill';
import { groupOutletsByRegion } from '@/lib/outlet-regions';
import type { DashboardFilterOption } from '@/types/dashboard';

/**
 * The outlets' checkboxes (hi-fi v0.1, Outlet filter): each region a sticky
 * header over its outlets, collapsed at first, ticked as a whole or in part;
 * a search for an outlet or a region opens the regions it finds. Each tick
 * applies at once. It starts from the filter as applied each time it opens
 * and applies what is left when it closes, so it lives only while open: in
 * the pill's popover (`OutletsFilter`) or a row of the Filters sheet.
 */
const props = defineProps<{
    options: DashboardFilterOption[];
    /** The chosen outlet ids; none is All. */
    modelValue: string[];
}>();

const emit = defineEmits<{
    'update:modelValue': [ids: string[]];
}>();

const query = ref('');
const expanded = ref(new Set<string>());
const list = useTemplateRef<HTMLElement>('list');
const selection = useLiveSelection(
    toRef(props, 'options'),
    toRef(props, 'modelValue'),
    (ids) => emit('update:modelValue', ids),
);
selection.hydrate();

const groups = computed(() => groupOutletsByRegion(props.options));
const sections = computed(() =>
    outletSections(groups.value, query.value, expanded.value),
);

function chosenIn(outlets: readonly DashboardFilterOption[]): number {
    return outlets.filter((outlet) => selection.isChosen(outlet.id)).length;
}

function toggleRegion(outlets: readonly DashboardFilterOption[]) {
    selection.toggleMany(
        outlets.map((outlet) => outlet.id),
        chosenIn(outlets) < outlets.length,
    );
}

function toggleOpen(region: string) {
    const next = new Set(expanded.value);

    if (!next.delete(region)) {
        next.add(region);
    }

    expanded.value = next;
}

function clearSearch() {
    query.value = '';
    list.value?.scrollTo({ top: 0 });
}
</script>

<template>
    <div class="filter-dim-head">
        <FilterCheck
            class="filter-chkrow--all"
            :checked="
                groupChecked(selection.draft.value.length, options.length)
            "
            @toggle="selection.toggleAll"
        >
            {{ __('Select All') }}
        </FilterCheck>
        <span class="filter-dim-acts">
            <button type="button" @click="selection.reset">
                {{ __('Reset') }}
            </button>
            <i aria-hidden="true">|</i>
            <button type="button" @click="selection.clear">
                {{ __('Clear') }}
            </button>
        </span>
    </div>
    <div class="filter-outlets-search">
        <IconSearch aria-hidden="true" />
        <input
            v-model="query"
            type="text"
            class="filter-dim-q"
            autocomplete="off"
            :placeholder="__('Search for outlet or region')"
            :aria-label="__('Search for outlet or region')"
        />
        <button
            v-if="query"
            type="button"
            class="filter-outlets-search-x"
            :aria-label="__('Clear the search')"
            @click="clearSearch"
        >
            <IconX aria-hidden="true" />
        </button>
    </div>
    <div ref="list" class="filter-outlets-list">
        <div
            v-for="section in sections"
            :key="section.region"
            class="filter-region"
        >
            <div class="filter-region-head">
                <div class="filter-region-in">
                    <FilterCheck
                        class="filter-region-check"
                        :checked="
                            groupChecked(
                                chosenIn(section.outlets),
                                section.outlets.length,
                            )
                        "
                        @toggle="toggleRegion(section.outlets)"
                    >
                        <span class="filter-region-name">
                            {{ section.region }}
                        </span>
                        <span class="filter-region-count">
                            {{
                                __('(:count of :total selected)', {
                                    count: String(chosenIn(section.outlets)),
                                    total: String(section.outlets.length),
                                })
                            }}
                        </span>
                    </FilterCheck>
                    <button
                        v-if="!query.trim()"
                        type="button"
                        class="filter-region-x"
                        :aria-expanded="section.open"
                        :aria-label="
                            section.open
                                ? __('Collapse :region', {
                                      region: section.region,
                                  })
                                : __('Expand :region', {
                                      region: section.region,
                                  })
                        "
                        @click="toggleOpen(section.region)"
                    >
                        <IconChevronRight aria-hidden="true" />
                    </button>
                </div>
            </div>
            <div
                v-if="section.open"
                class="filter-region-list"
                role="group"
                :aria-label="section.region"
            >
                <FilterCheck
                    v-for="outlet in section.shown"
                    :key="outlet.id"
                    class="filter-region-row"
                    :checked="selection.isChosen(outlet.id)"
                    @toggle="selection.toggle(outlet.id)"
                >
                    <span class="filter-chkrow-text">
                        {{ outlet.label }}
                    </span>
                </FilterCheck>
            </div>
        </div>
        <p v-if="sections.length === 0" class="filter-dim-none">
            {{
                __('No outlets or regions match “:query”', {
                    query: query.trim(),
                })
            }}
        </p>
    </div>
    <div class="filter-dim-foot">
        {{
            __(':count of :total selected', {
                count: String(selection.draft.value.length),
                total: String(options.length),
            })
        }}
    </div>
</template>
