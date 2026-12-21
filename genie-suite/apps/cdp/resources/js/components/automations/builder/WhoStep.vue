<script setup lang="ts">
import { IconUsers } from '@tabler/icons-vue';
import { inject } from 'vue';
import { AUTOMATION_BUILDER, triggerAudience } from '@/automationBuilder';
import OutletsSection from '@/components/campaigns/builder/OutletsSection.vue';
import FormSection from '@/components/form/FormSection.vue';
import { __, formatNumber } from '@/i18n';

/**
 * Step 2 of an Automation, Who (`stepWhoAuto`): the Members its trigger happens to, locked, with about how many a
 * month; then the Preferred Outlet, as a Campaign's.
 */
const { plan, reach } = inject(AUTOMATION_BUILDER)!;
</script>

<template>
    <FormSection :title="__('Members')" :description="__('Every member this happens to, who agreed to marketing.')">
        <div class="lockrow">
            <span class="lockv" data-test="audience"><IconUsers :size="14" aria-hidden="true" /><span>{{ plan.trigger ? triggerAudience(plan.trigger) : __('Not set') }}</span></span>
            <span v-if="plan.trigger && reach" class="fld-hint m-0 tabular-nums" data-test="audience-month">{{ __('About :count a month', { count: formatNumber(reach.members) }) }}</span>
        </div>
    </FormSection>

    <OutletsSection />
</template>
