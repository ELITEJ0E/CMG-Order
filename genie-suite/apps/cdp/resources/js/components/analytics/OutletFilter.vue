<script setup lang="ts">
import { Popover, PopoverContent } from '@genie/ui/components/popover';
import { router } from '@inertiajs/vue3';
import { IconMapPin } from '@tabler/icons-vue';
import { computed, ref } from 'vue';
import OutletChecklist from '@/components/list/OutletChecklist.vue';
import FilterPill from '@/components/page/FilterPill.vue';
import { __, formatNumber } from '@/i18n';
import type { OutletChoice } from '@/types/cdp';

/**
 * An analytics page's Outlets filter (CDP hi-fi v1.0 `shell.js` `wireDims`, `outlet-filter.html`; the Dashboard's
 * OutletsPicker): the pill reads "Outlets: All" or "Outlets (3)" and turns Beely blue away from all of them; its
 * popover has Select All (ticked, part ticked or empty) with Reset (all) and Clear (none) beside it, a search, the
 * outlets A to Z, and "3 of 12 selected" with Done. Every tick applies at once, kept in the URL's `outlets`; closing
 * keeps what is picked. None ticked shows every outlet, not an empty page (the user, 2026-11-25): Clear unticks them
 * all so one can be ticked, and the page reads all outlets meanwhile. The popover's body is OutletChecklist's.
 */
const props = defineProps<{
    choice: OutletChoice;
}>();

const open = ref(false);

const all = computed(() => props.choice.options.map((option) => option.id));
/** What is picked, shown at once while the page reloads with it. */
const picked = ref<string[]>(props.choice.picked ?? all.value);

/** None ticked reads as every outlet. */
const everyOutlet = computed(() => picked.value.length === 0 || picked.value.length === all.value.length);
const label = computed(() => (everyOutlet.value ? __('Outlets: All') : __('Outlets (:count)', { count: formatNumber(picked.value.length) })));

function apply(ids: string[]): void {
    picked.value = all.value.filter((id) => ids.includes(id));

    const url = new URL(window.location.href);

    if (everyOutlet.value) {
        url.searchParams.delete('outlets');
    } else {
        url.searchParams.set('outlets', picked.value.join(','));
    }

    router.get(url.pathname + url.search, {}, { preserveState: true, preserveScroll: true, replace: true });
}
</script>

<template>
    <Popover v-model:open="open">
        <FilterPill
            :icon="IconMapPin"
            :label="label"
            :applied="!everyOutlet"
            :open="open"
            :chevron="true"
            :clear-label="__('Clear the Outlets filter')"
            :disabled="choice.options.length === 0"
            data-test="outlets"
            @clear="apply(all)"
        />
        <PopoverContent align="start" :side-offset="6" :collision-padding="12" class="filter-pop filter-dim outlet-pick" :aria-label="__('Outlets')" data-test="outlets-pop">
            <OutletChecklist :options="choice.options" :picked="picked" @pick="apply" @done="open = false">
                <template #actions>
                    <button type="button" data-test="outlets-reset" @click="apply(all)">{{ __('Reset') }}</button>
                    <i aria-hidden="true">|</i>
                    <button type="button" data-test="outlets-clear" @click="apply([])">{{ __('Clear') }}</button>
                </template>
                <template #count>{{
                    picked.length === 0 ? __('None ticked: all outlets') : __(':count of :total selected', { count: formatNumber(picked.length), total: formatNumber(all.length) })
                }}</template>
            </OutletChecklist>
        </PopoverContent>
    </Popover>
</template>
