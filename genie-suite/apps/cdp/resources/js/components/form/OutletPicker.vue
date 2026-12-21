<script setup lang="ts">
import { IconBuildingStore, IconChevronDown } from '@tabler/icons-vue';
import { PopoverContent, PopoverPortal, PopoverRoot, PopoverTrigger } from 'reka-ui';
import { computed, ref } from 'vue';
import OutletChecklist from '@/components/list/OutletChecklist.vue';
import { __, formatNumber } from '@/i18n';

/**
 * Choose Outlets (CDP prototype v1.1 `kit-fields.js` `renderOutletPicker`): a box with the store icon reads what is
 * picked (v1.1 `outletSummaryLabel`: "No outlets selected", "All outlets (12)" or "3 of 12 outlets selected") and opens
 * the outlets popover: Select All with Reset, which clears to none (v1.1 `resetOutlets`), a search, the outlets, and
 * "3 of 12 selected" with Done. A search no outlet is offers "Use “…”" for an outlet no order has carried yet; one
 * picked so is listed with the rest, to untick.
 */
defineOptions({ inheritAttrs: false });

const props = withDefaults(
    defineProps<{
        options: { id: string; name: string }[];
        invalid?: boolean;
        /** The box's `data-test`; the popover's parts start with it too. */
        testId?: string;
    }>(),
    { invalid: false, testId: 'outlet-picker' },
);

const model = defineModel<string[]>({ required: true });

const open = ref(false);

/** The outlets, then any picked that they don't hold (one added as typed), by its ID. */
const listed = computed(() => [...props.options, ...model.value.filter((id) => !props.options.some((option) => option.id === id)).map((id) => ({ id, name: id }))]);

const label = computed(() => {
    if (model.value.length === 0) {
        return __('No outlets selected');
    }

    return model.value.length === listed.value.length
        ? __('All outlets (:count)', { count: formatNumber(listed.value.length) })
        : __(':count of :total outlets selected', { count: formatNumber(model.value.length), total: formatNumber(listed.value.length) });
});
</script>

<template>
    <PopoverRoot v-model:open="open">
        <PopoverTrigger
            v-bind="$attrs"
            type="button"
            class="dd-trig outlet-trig"
            :class="{ 'is-bad': invalid }"
            :aria-label="`${__('Outlets')}: ${label}`"
            :aria-invalid="invalid || undefined"
            :data-test="testId"
            @keydown.down.prevent="open = true"
        >
            <IconBuildingStore class="dd-trig-ic" aria-hidden="true" />
            <span class="dd-trig-l">{{ label }}</span>
            <IconChevronDown class="dd-trig-chev" aria-hidden="true" />
        </PopoverTrigger>
        <PopoverPortal>
            <PopoverContent align="start" :side-offset="6" :collision-padding="12" class="filter-pop filter-dim outlet-pick outlet-choose" :aria-label="__('Outlets')" :data-test="`${testId}-pop`">
                <OutletChecklist
                    :options="listed"
                    :picked="model"
                    :test-id="testId"
                    :row-test-id="`${testId}-outlet`"
                    allow-new
                    @pick="(ids: string[]) => (model = ids)"
                    @add="(id: string) => (model = [...model, id])"
                    @done="open = false"
                >
                    <template #actions>
                        <button type="button" :data-test="`${testId}-reset`" @click="model = []">{{ __('Reset') }}</button>
                    </template>
                </OutletChecklist>
            </PopoverContent>
        </PopoverPortal>
    </PopoverRoot>
</template>
