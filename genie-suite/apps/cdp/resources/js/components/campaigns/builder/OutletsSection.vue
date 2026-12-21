<script setup lang="ts">
import { computed, inject } from 'vue';
import { BUILDER_MESSAGE } from '@/campaignBuilder';
import Dropdown from '@/components/form/Dropdown.vue';
import FormField from '@/components/form/FormField.vue';
import FormSection from '@/components/form/FormSection.vue';
import SegmentedSwitch from '@/components/page/SegmentedSwitch.vue';
import { __, formatNumber } from '@/i18n';

/**
 * The Preferred Outlet (`outletsSec`), the same section for a Campaign and an Automation: All Outlets, or only Members
 * who order most at one of the outlets chosen.
 */
const { plan, page, problems, error } = inject(BUILDER_MESSAGE)!;

const outletOptions = computed(() => page.outlets.map((outlet) => ({ value: outlet.id, label: outlet.name })));

type OutletMode = 'all' | 'choose';

const outletModes: { value: OutletMode; label: string }[] = [
    { value: 'all', label: __('All Outlets') },
    { value: 'choose', label: __('Choose Outlets') },
];

/** Choose Outlets with none picked is said at once, as the prototype's picker does, not only once the step is left. */
const outletsError = computed(() => error('outlets') ?? (plan.outlets?.length === 0 ? problems.value.outlets : undefined));

/** All Outlets forgets the outlets picked; Choose Outlets starts with none. */
const outletMode = computed<OutletMode>({
    get: () => (plan.outlets === null ? 'all' : 'choose'),
    set: (mode) => (plan.outlets = mode === 'all' ? null : (plan.outlets ?? [])),
});
</script>

<template>
    <FormSection :title="__('Preferred Outlet')" :description="__('Members whose preferred outlet is one of these.')">
        <SegmentedSwitch v-model="outletMode" :options="outletModes" :aria-label="__('Preferred Outlet')" class="w-fit" data-test="outlet-mode" />
        <FormField v-if="plan.outlets !== null" :label="__('Outlets')" for="outlets" bare :error="outletsError">
            <Dropdown
                id="outlets"
                :model-value="plan.outlets"
                :options="outletOptions"
                :placeholder="page.outlets.length ? __('Choose outlets') : __('No outlets in the Member facts yet')"
                :aria-label="__('Outlets')"
                :invalid="!!outletsError"
                :disabled="page.outlets.length === 0"
                multiple
                searchable
                class="w-full max-w-72"
                test-id="outlets"
                @update:model-value="(value) => (plan.outlets = value as string[])"
            />
        </FormField>
        <p v-else class="fld-hint" data-test="all-outlets">{{ __('All :count outlets.', { count: formatNumber(page.outlets.length) }) }}</p>
        <p class="fld-hint">{{ __("A member's preferred outlet is the one they order from most.") }}</p>
    </FormSection>
</template>
