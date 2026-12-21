<script setup lang="ts" generic="T extends string | number">
import { Popover, PopoverContent } from '@genie/ui/components/popover';
import { computed, ref } from 'vue';
import FilterCheck from '@/components/list/FilterCheck.vue';
import { __, formatNumber } from '@/i18n';
import FilterPill from './FilterPill.vue';

/**
 * A card head's Compare picker (CDP hi-fi v1.0 `shell.js` `comparePicker`): a pick that opens a list of records to set
 * beside this one, with a search box and ticks, up to `max`. The pill reads "Compare vouchers (2)"; the list's foot
 * counts the picks and clears them. The design system's filter popover and checkbox rows.
 */
const props = withDefaults(
    defineProps<{
        /** The pill and the popover's name: "Compare vouchers". */
        label: string;
        /** The search box's placeholder: "Search vouchers". */
        searchLabel: string;
        items: { id: T; name: string; sub?: string }[];
        max?: number;
        testId?: string;
    }>(),
    { max: 4, testId: 'compare' },
);

const model = defineModel<T[]>({ required: true });

const open = ref(false);
const query = ref('');

const shown = computed(() => {
    const words = query.value.trim().toLocaleLowerCase();

    return words === '' ? props.items : props.items.filter((item) => item.name.toLocaleLowerCase().includes(words));
});

const full = computed(() => model.value.length >= props.max);

function tick(id: T): void {
    model.value = model.value.includes(id) ? model.value.filter((picked) => picked !== id) : [...model.value, id];
}
</script>

<template>
    <Popover v-model:open="open">
        <FilterPill
            small
            :chevron="true"
            :label="model.length ? __(':label (:count)', { label, count: model.length }) : label"
            :applied="false"
            :open="open"
            :clear-label="label"
            :disabled="items.length === 0"
            :data-test="testId"
        />
        <PopoverContent align="end" :side-offset="6" :collision-padding="12" class="filter-pop filter-dim cmp-pick" :aria-label="label" :data-test="`${testId}-pop`">
            <input v-model="query" type="search" class="filter-dim-q" :placeholder="searchLabel" :aria-label="searchLabel" />
            <div class="filter-dim-list" role="group" :aria-label="label">
                <FilterCheck
                    v-for="item in shown"
                    :key="item.id"
                    :checked="model.includes(item.id)"
                    :disabled="full && !model.includes(item.id)"
                    :data-test="`${testId}-${item.id}`"
                    @toggle="tick(item.id)"
                >
                    <span class="cmp-pick-text">
                        <span class="filter-chkrow-text">{{ item.name }}</span>
                        <span v-if="item.sub" class="cmp-pick-sub">{{ item.sub }}</span>
                    </span>
                </FilterCheck>
                <p v-if="shown.length === 0" class="filter-dim-none">{{ __('Nothing matches “:query”', { query }) }}</p>
            </div>
            <div class="filter-dim-foot cmp-pick-foot">
                <span data-test="compare-count">{{ __(':picked of :max picked', { picked: formatNumber(model.length), max: formatNumber(max) }) }}</span>
                <button type="button" :disabled="model.length === 0" data-test="compare-clear" @click="model = []">{{ __('Clear') }}</button>
            </div>
        </PopoverContent>
    </Popover>
</template>
