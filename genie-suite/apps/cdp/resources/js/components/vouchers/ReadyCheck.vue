<script setup lang="ts">
import { computed } from 'vue';
import type { ReadinessCheck } from '@/campaignBuilder';
import ReadinessRows from '@/components/campaigns/page/ReadinessRows.vue';
import Panel from '@/components/page/Panel.vue';
import { __, formatDate } from '@/i18n';
import { orderTypeLabel } from '@/members';
import type { VoucherCarrierRow, VoucherRow } from '@/types/cdp';
import { datesText, discountText, distributionName } from '@/vouchers';

/**
 * A Voucher before it starts (CDP prototype v1.1 `voucher.html` `notYet()`), in place of Performance while it is
 * Ready or Scheduled (a Draft has its own page): Launch Readiness once something starts it, Ready to Issue until then. Three checks, as the
 * Campaign page's Pre-Send Readiness lists its own: the offer and terms; what starts it (the Campaign whose first send
 * does, or that carries it with no send day set yet; the Campaign or Automation that carries it from its first day;
 * its first day alone, in Wallets from it for a Direct to Wallet one (ADR-049), or its code active from it for a promo
 * one (ADR-050); or a warning that nothing gives it yet); where Members use it. Then its actions: the page's matching action and Send to Test Members.
 */
const props = defineProps<{
    voucher: Pick<VoucherRow, 'stage' | 'terms' | 'validity' | 'distribution'>;
    /** What carries it (Campaigns Sending It), the latest Campaign first. */
    carriers: Pick<VoucherCarrierRow, 'kind' | 'name' | 'status'>[];
}>();

defineSlots<{
    /** The matching action, then Send to Test Members (`page-btn page-btn--sm`). */
    actions?: () => unknown;
}>();

/** Something starts it (Scheduled): its first day, or a Campaign's first send, whose day may not be set yet. */
const scheduled = computed(() => props.voucher.stage.key === 'scheduled');
/** The day it starts, once known. */
const start = computed(() => (scheduled.value ? props.voucher.stage.startsOn : null));

const subtitle = computed(() => {
    if (start.value !== null) {
        return __('Starts :date. Performance figures fill in once members redeem it.', { date: formatDate(start.value) });
    }

    if (scheduled.value) {
        return __('Starts with :campaign\'s first send, on a day not set yet. Performance figures fill in once members redeem it.', { campaign: props.voucher.stage.campaign ?? '' });
    }

    return __('Saved and ready to issue. Performance figures fill in once members redeem it.');
});

/** What starts it, or what it still needs. */
function startCheck(): ReadinessCheck {
    const stage = props.voucher.stage;
    const startsOn = start.value;

    if (scheduled.value && startsOn === null) {
        return { key: 'start', kind: 'warn', lead: __('Linked to campaign'), text: __(':campaign, send day not set yet', { campaign: stage.campaign ?? '' }), counted: true };
    }

    if (startsOn === null) {
        return {
            key: 'start',
            kind: 'warn',
            lead: __('Not attached to a campaign yet'),
            text: __('send it in a campaign to issue it to members'),
            counted: true,
        };
    }

    const date = formatDate(startsOn);

    if (props.voucher.distribution === 'wallet') {
        return { key: 'start', kind: 'pos', lead: distributionName('wallet'), text: __('in eligible members\' Wallets from :date', { date }), counted: true };
    }

    // A promo Voucher's first batch is made at Create, so it is Scheduled to its first day, never Ready (ADR-050 §5).
    if (props.voucher.distribution === 'promo_code') {
        return { key: 'start', kind: 'pos', lead: __('Promo code scheduled'), text: __('active from :date', { date }), counted: true };
    }

    if (stage.campaign !== null) {
        return { key: 'start', kind: 'pos', lead: __('Linked to campaign'), text: __(':campaign, sends :date', { campaign: stage.campaign, date }), counted: true };
    }

    // A Campaign not ended or an Automation switched on gives it from its first day (VoucherCarrier `live`).
    const carrier = props.carriers.find((one) => (one.kind === 'campaign' ? one.status !== 'ended' : one.status === 'on'));

    if (carrier !== undefined) {
        return {
            key: 'start',
            kind: 'pos',
            lead: carrier.kind === 'campaign' ? __('Linked to campaign') : __('Linked to automation'),
            text: __(':campaign, starts :date', { campaign: carrier.name, date }),
            counted: true,
        };
    }

    return { key: 'start', kind: 'pos', lead: __('Launch scheduled'), text: __('starts on :date', { date }), counted: true };
}

const checks = computed<ReadinessCheck[]>(() => {
    const terms = props.voucher.terms;

    return [
        {
            key: 'terms',
            kind: 'pos',
            lead: __('Offer and terms set'),
            text:
                props.voucher.validity.mode === 'until_paused'
                    ? __(':offer, valid from :date until paused', { offer: discountText(terms), date: terms.valid_from ? formatDate(terms.valid_from) : '' })
                    : __(':offer, valid :dates', { offer: discountText(terms), dates: datesText(terms) ?? '' }),
            counted: true,
        },
        startCheck(),
        {
            key: 'channels',
            kind: 'pos',
            lead: __('Redemption channels ready'),
            text: terms.order_types?.length ? __('Mobile App, :types', { types: terms.order_types.map(orderTypeLabel).join(', ') }) : __('Mobile App'),
            counted: true,
        },
    ];
});
</script>

<template>
    <Panel :title="scheduled ? __('Launch Readiness') : __('Ready to Issue')" :description="subtitle" data-test="ready-check">
        <ReadinessRows :checks="checks" />
        <div v-if="$slots.actions" class="ready-acts" data-test="ready-actions">
            <slot name="actions" />
        </div>
    </Panel>
</template>
