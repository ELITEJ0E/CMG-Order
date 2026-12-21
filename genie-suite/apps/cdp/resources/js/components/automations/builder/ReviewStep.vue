<script setup lang="ts">
import { computed, inject } from 'vue';
import type { AutomationPlan } from '@/automationBuilder';
import { AUTOMATION_BUILDER, automationChecks, automationStepLabel, automationStepOf, timingLabel } from '@/automationBuilder';
import { offerText } from '@/campaigns';
import AutomationFlow from '@/components/automations/builder/AutomationFlow.vue';
import EditNotice from '@/components/automations/builder/EditNotice.vue';
import FixRows from '@/components/campaigns/builder/FixRows.vue';
import ReadinessCard from '@/components/campaigns/builder/ReadinessCard.vue';
import { __, formatMoney } from '@/i18n';
import { sendChannelLabel } from '@/messaging';

/**
 * The last step of an Automation, Review (`reviewAuto`, frames 7 and 8): the edit notice, what is still missing, each
 * a row that opens its step, Pre-Send Readiness, and, on Make It Automatic onto one already set up, what changes (Now
 * and After You Save); then the Flow, each box with its Edit, and what a month costs.
 */
const { plan, page, reach, problems, steps, go, brand, vouchers } = inject(AUTOMATION_BUILDER)!;

const fixes = computed(() => Object.entries(problems.value).map(([field, message]) => ({ field, message, step: automationStepOf(field) })));
const checks = computed(() => automationChecks(plan, reach.value, brand.value));

// ---- Now and After You Save (`autoTable`): Make It Automatic onto a set-up Automation.

const none = (): string => __('None');
const templateName = (id: number | null): string => (id === null ? __('Not set') : (page.templates.find((one) => one.id === id)?.name ?? __('Not set')));
const channelsText = (one: Pick<AutomationPlan, 'channels'>): string =>
    page.channelOrder.filter((channel) => one.channels.includes(channel)).map(sendChannelLabel).join(', ');

const compare = computed(() => {
    const editing = page.editing;

    if (!page.from || !editing) {
        return null;
    }

    const now = editing.plan;
    const sends = (one: Pick<AutomationPlan, 'channels'>, channel: 'whatsapp' | 'sms' | 'push'): boolean => one.channels.includes(channel);
    const rows: { key: string; label: string; now: string; after: string }[] = [
        {
            key: 'voucher',
            label: __('Voucher'),
            now: editing.offer ? offerText(editing.offer) : none(),
            after: vouchers.value?.find((one) => one.id === plan.voucher_id)?.name ?? none(),
        },
        { key: 'channels', label: __('Channels'), now: channelsText(now) || none(), after: channelsText(plan) || __('Not set') },
        {
            key: 'template',
            label: __('WhatsApp template'),
            now: sends(now, 'whatsapp') ? templateName(now.whatsapp_template_id) : none(),
            after: sends(plan, 'whatsapp') ? templateName(plan.whatsapp_template_id) : none(),
        },
    ];

    if (sends(now, 'sms') || sends(plan, 'sms')) {
        rows.push({ key: 'sms', label: __('SMS text'), now: sends(now, 'sms') ? (now.sms_body ?? '') : none(), after: sends(plan, 'sms') ? (plan.sms_body ?? '') : none() });
    }

    if (sends(now, 'push') || sends(plan, 'push')) {
        const push = (one: AutomationPlan): string => (sends(one, 'push') ? `${one.push_title ?? ''}: ${one.push_body ?? ''}` : none());
        rows.push({ key: 'push', label: __('Push Notification'), now: push(now), after: push(plan) });
    }

    rows.push({ key: 'timing', label: __('Timing'), now: timingLabel(now) ?? none(), after: timingLabel(plan) ?? __('Not set') });

    return { name: editing.name, rows };
});
</script>

<template>
    <div class="tsec-review flex flex-col gap-4" data-test="review">
        <EditNotice />

        <FixRows :fixes="fixes" :steps="steps" :label="automationStepLabel" @go="go" />

        <ReadinessCard v-if="checks.length" :checks="checks" />

        <div v-if="compare" class="data-tbl-wrap cmp-auto" data-test="now-after">
            <table class="data-tbl data-tbl--card">
                <thead>
                    <tr>
                        <th scope="col"><span class="sr-only">{{ __('What') }}</span></th>
                        <th scope="col">{{ __(':name Now', { name: compare.name }) }}</th>
                        <th scope="col">{{ __('After You Save') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in compare.rows" :key="row.key" :data-test="`now-after-${row.key}`">
                        <td><b>{{ row.label }}</b></td>
                        <td>{{ row.now }}</td>
                        <td>
                            <span v-if="row.now === row.after" class="text-(--ink3)">{{ __('No change') }}</span>
                            <b v-else>{{ row.after }}</b>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <AutomationFlow review />

        <div class="fl-cost" data-test="month-cost">
            <span class="fl-cost-k">{{ __('Cost') }}</span>
            <span class="fl-cost-v">
                <b class="tabular-nums">{{ __('about :cost', { cost: formatMoney(reach && plan.channels.length ? reach.cost : 0, 'MYR') }) }}</b> {{ __('a month') }}
            </span>
            <span class="fl-cost-s">{{ __('Excludes Discount Given.') }}</span>
        </div>
    </div>
</template>
