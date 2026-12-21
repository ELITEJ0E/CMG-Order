<script setup lang="ts">
import { IconBolt, IconClock, IconSend, IconTarget, IconTicket, IconUsers } from '@tabler/icons-vue';
import { computed, inject } from 'vue';
import type { AutomationStepKey } from '@/automationBuilder';
import { AUTOMATION_BUILDER, timingLabel } from '@/automationBuilder';
import { outletsText } from '@/campaignBuilder';
import { triggerLabel } from '@/campaigns';
import FlowBoxes from '@/components/automations/FlowBoxes.vue';
import type { FlowBox, FlowChannel } from '@/components/automations/FlowBoxes.vue';
import { __, formatNumber } from '@/i18n';

/**
 * The Flow (`flowHtml`, frame 2b): the Automation top to bottom as it runs for one Member, filling in as the steps are
 * set: its trigger, the wait, who, the offer, the message on each channel in the Tenant's order (each Member gets the
 * first that reaches them), and what it tracks. Beside Trigger, Who and Offer each box opens its step, the open
 * step's grey; on Review it is the review itself, each box with its Edit and Who as the Members it messages a month.
 * The trigger is locked once picked, and Tracks has no step. The Automation's page draws its own, read only.
 */
const props = defineProps<{ review?: boolean }>();
const { plan, page, reach, template, stepKey, go, vouchers } = inject(AUTOMATION_BUILDER)!;

const outlets = computed(() => outletsText(plan, page.outlets));
const voucher = computed(() => vouchers.value?.find((one) => one.id === plan.voucher_id)?.name ?? null);
const chosen = computed(() => plan.channels.length > 0);

const who = computed(() => {
    if (plan.trigger === null || reach.value === null) {
        return null;
    }

    if (props.review) {
        return chosen.value ? __('About :count members a month', { count: formatNumber(reach.value.will) }) : null;
    }

    return __('About :count a month, :outlets', { count: formatNumber(reach.value.members), outlets: outlets.value });
});

const boxes = computed<FlowBox[]>(() => [
    { key: 'trigger', icon: IconBolt, label: __('Trigger'), step: null, value: plan.trigger ? triggerLabel(plan.trigger) : null },
    { key: 'wait', icon: IconClock, label: __('Wait'), step: 'trigger', value: timingLabel(plan) },
    {
        key: 'who',
        icon: IconUsers,
        label: __('Who'),
        step: 'who',
        value: who.value,
        sub: props.review && plan.trigger && reach.value ? __('Of :count the trigger reaches, :outlets', { count: formatNumber(reach.value.members), outlets: outlets.value }) : undefined,
    },
    { key: 'offer', icon: IconTicket, label: __('Offer'), step: 'offer', value: voucher.value ?? (plan.trigger ? __('No voucher: message only') : null) },
    {
        key: 'message',
        icon: IconSend,
        label: __('Message'),
        step: 'message',
        value: chosen.value ? '' : null,
        sub: props.review && plan.channels.includes('whatsapp') ? __('Template: :name', { name: template.value?.name ?? __('Not set') }) : undefined,
    },
    { key: 'tracks', icon: IconTarget, label: __('Tracks'), step: null, value: __('Ordered After, within 14 days') },
]);

const channels = computed<FlowChannel[]>(() =>
    page.channelOrder.map((channel) => ({ channel, on: plan.channels.includes(channel), value: reach.value ? __('about :count', { count: formatNumber(reach.value.by[channel] ?? 0) }) : '' })),
);
</script>

<template>
    <FlowBoxes :boxes="boxes" :channels="channels" :mode="review ? 'review' : 'build'" :active="stepKey" @go="(step) => go(step as AutomationStepKey)" />
</template>
