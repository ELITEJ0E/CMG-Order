<script setup lang="ts">
import { IconAlertTriangle, IconPlus } from '@tabler/icons-vue';
import { computed, inject } from 'vue';
import { BUILDER_MESSAGE, quietHoursText } from '@/campaignBuilder';
import type { CampaignPlan } from '@/campaignBuilder';
import Dropdown from '@/components/form/Dropdown.vue';
import FormField from '@/components/form/FormField.vue';
import FormSection from '@/components/form/FormSection.vue';
import HoverTip from '@/components/page/HoverTip.vue';
import { handoffHref } from '@/handoff';
import { __ } from '@/i18n';
import { voucherTypeName } from '@/vouchers';

/**
 * Step 3, Offer (`stepOffer`): a Voucher that lands in members' Wallets with the first send, or with an Automation's
 * message, or none. A self-promote Campaign must have one, which members claim in the Mobile App. New Voucher opens the
 * Voucher builder in a new tab, and says so before staff go (v1.1 `newTab`); the Voucher made there comes back picked
 * (W8), live once created (ADR-041 §3). Vouchers need the Mobile App. `fixed`: once a send has given it, a Campaign's
 * voucher stays (D7), so Edit shows it fixed. Each Voucher in the dropdown names its kind under it; once one is picked,
 * a hint says its kind and how long a copy lasts (a month-end one to the end of the month, or on a birthday Automation
 * of the birthday month, ADR-041 §5), and for the outlet and quiet time goals where it works (v1.1 `stepOffer`, W12). No voucher swaps a WhatsApp template that names the voucher
 * for the message-only starter, and a voucher swaps it back (`pickV`, CP-11).
 */
const props = withDefaults(defineProps<{ kind: 'campaign' | 'promo' | 'automation'; fixed?: boolean }>(), { fixed: false });
const { plan, page, error, vouchers, handoff, pickVoucher } = inject(BUILDER_MESSAGE)!;

const parent = computed(() => (props.kind === 'automation' ? 'automation' : 'campaign'));
const newHref = computed(() => handoffHref('/vouchers/create', handoff('voucher')));

const promo = computed(() => props.kind === 'promo');
const caption = computed(() =>
    promo.value
        ? __('Members claim it in the Mobile App.')
        : props.kind === 'automation'
          ? __('It lands in members\' wallets with the message.')
          : __('It lands in members\' wallets with the first send.'),
);
const options = computed(() => [
    ...(promo.value ? [] : [{ value: '' as const, label: __('No voucher: message only') }]),
    ...(vouchers.value ?? []).map((voucher) => ({ value: voucher.id, label: voucher.name, sub: voucher.type ? voucherTypeName(voucher.type) : undefined })),
]);

/** The picked Voucher's kind and how long a copy lasts, and where it works for the outlet and quiet time goals. */
const hint = computed(() => {
    const voucher = (vouchers.value ?? []).find((one) => one.id === plan.voucher_id);

    if (!voucher?.type) {
        return null;
    }

    const campaign = plan as typeof plan & Partial<Pick<CampaignPlan, 'goal' | 'details'>>;
    const parts = [voucherTypeName(voucher.type)];

    if (voucher.validity === 'month_end') {
        // A birthday Automation's copy lasts to the end of the birthday month (B2); any other's, the month it is given.
        const birthday = props.kind === 'automation' && 'trigger' in plan && plan.trigger === 'birthday';

        parts.push(birthday ? __('valid to the end of the birthday month') : __('valid to the end of the month'));
    } else if (voucher.validDays) {
        parts.push(voucher.validDays === 1 ? __('valid 1 day') : __('valid :days days', { days: voucher.validDays }));
    }

    let where = '';

    if (campaign.goal === 'one_outlet' && campaign.details?.outlet) {
        const outlet = page.outlets.find((one) => one.id === campaign.details?.outlet)?.name ?? campaign.details.outlet;

        where = ` ${__('(:outlet only)', { outlet })}`;
    } else if (campaign.goal === 'quiet_time' && campaign.details) {
        const hours = quietHoursText(campaign.details);

        where = hours ? ` ${__('(only at :hours)', { hours })}` : '';
    }

    return `${parts.join(', ')}${where}.`;
});
</script>

<template>
    <FormSection
        :title="__('Voucher')"
        :optional="!promo"
        :description="caption"
    >
        <p v-if="vouchers === null" class="form-note form-note--warn" data-test="vouchers-need-app">
            <IconAlertTriangle aria-hidden="true" />{{ kind === 'automation' ? __('Vouchers need the Mobile App, so this automation sends a message only.') : __('Vouchers need the Mobile App, so this campaign sends a message only.') }}
        </p>
        <FormField v-else :label="__('Voucher')" for="voucher" bare :error="error('voucher_id')">
            <span class="vrow">
                <Dropdown
                    id="voucher"
                    :model-value="plan.voucher_id ?? ''"
                    :options="options"
                    :placeholder="promo ? __('Choose a voucher') : __('No voucher: message only')"
                    :aria-label="__('Voucher')"
                    :invalid="!!error('voucher_id')"
                    :disabled="fixed"
                    searchable
                    class="w-full max-w-110"
                    test-id="voucher"
                    @update:model-value="(value) => pickVoucher(value === '' ? null : Number(value))"
                />
                <HoverTip
                    v-if="!fixed"
                    :tip="parent === 'automation' ? __('Opens the voucher builder in a new tab. Your automation stays open here.') : __('Opens the voucher builder in a new tab. Your campaign stays open here.')"
                >
                    <a
                        :href="newHref"
                        target="_blank"
                        rel="noopener"
                        class="page-btn page-btn--sec page-btn--sm"
                        :aria-label="__('New Voucher (opens in a new tab)')"
                        data-test="new-voucher"
                        ><IconPlus :size="14" aria-hidden="true" />{{ __('New Voucher') }}</a
                    >
                </HoverTip>
            </span>
        </FormField>
        <p v-if="hint" class="fld-hint" data-test="voucher-hint">{{ hint }}</p>
        <p v-if="fixed" class="fld-hint" data-test="voucher-fixed">{{ __('The voucher stays as it is once a message has given it.') }}</p>
        <p v-else-if="vouchers !== null && vouchers.length === 0" class="fld-hint">{{ __('No voucher can be given right now: create one, or resume a paused one.') }}</p>
    </FormSection>
</template>
