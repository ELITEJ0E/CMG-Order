<script setup lang="ts">
import { IconExternalLink } from '@tabler/icons-vue';
import { computed, inject } from 'vue';
import { BUILDER, outletsText } from '@/campaignBuilder';
import OutletsSection from '@/components/campaigns/builder/OutletsSection.vue';
import Dropdown from '@/components/form/Dropdown.vue';
import FormField from '@/components/form/FormField.vue';
import FormSection from '@/components/form/FormSection.vue';
import HoverTip from '@/components/page/HoverTip.vue';
import { handoffHref } from '@/handoff';
import { __, formatNumber } from '@/i18n';

/**
 * Step 2, Who (`stepWho`, `outletsSec`): the Segment, picked for the goal where the Tenant has the Prebuilt Segment it
 * calls for, then the Preferred Outlet, which narrows it to Members who order most at one of the outlets chosen. The
 * outlet goal's outlet is its own, set on the Goal step. Build a segment opens the Segment builder in a new tab, and
 * says so before staff go (v1.1 `newTab`); the Segment saved there comes back picked (W8).
 */
const { plan, page, error, segments, handoff } = inject(BUILDER)!;

const buildHref = computed(() => handoffHref('/segments/create', handoff('seg')));

// Each with how many it matched on its latest run (v1.1 "N members", W12).
const options = computed(() =>
    segments.value.map((segment) => ({
        value: segment.id,
        label: segment.name,
        sub: segment.members === null || segment.members === undefined ? undefined : segment.members === 1 ? __('1 member') : __(':count members', { count: formatNumber(segment.members) }),
        group: segment.prebuilt ? __('Prebuilt') : __('Your segments'),
    })),
);
</script>

<template>
    <FormSection :title="__('Segment')" :description="__('Only members who agreed to marketing are messaged.')">
        <FormField :label="__('Segment')" for="segment" bare :error="error('segment_id')">
            <Dropdown
                id="segment"
                :model-value="plan.segment_id ?? ''"
                :options="options"
                :placeholder="__('Choose a segment')"
                :aria-label="__('Segment')"
                :invalid="!!error('segment_id')"
                searchable
                class="w-full max-w-110"
                test-id="segment"
                @update:model-value="(value) => (plan.segment_id = value === '' ? null : Number(value))"
            />
        </FormField>
        <p class="fld-hint">
            <template v-if="plan.goal !== 'scratch' && plan.segment_id !== null">{{ __('Picked for your goal.') }} </template>
            {{ __('Need a different one?') }}
            <HoverTip :tip="__('Opens the segment builder in a new tab. Your campaign stays open here.')">
                <a :href="buildHref" target="_blank" rel="noopener" class="newtab" :aria-label="__('Build a segment (opens in a new tab)')" data-test="build-segment"
                    >{{ __('Build a segment') }}<IconExternalLink :size="12" aria-hidden="true"
                /></a>
            </HoverTip>
        </p>
    </FormSection>

    <FormSection v-if="plan.goal === 'one_outlet'" :title="__('Preferred Outlet')" :description="__('Set by your goal.')">
        <span class="goal-chip w-fit" data-test="goal-outlet-chip">{{ outletsText(plan, page.outlets) }}</span>
    </FormSection>

    <OutletsSection v-else />
</template>
