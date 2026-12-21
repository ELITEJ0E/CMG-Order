<script setup lang="ts">
import { computed } from 'vue';
import Panel from '@/components/page/Panel.vue';
import { __ } from '@/i18n';
import { useBrand } from '@/messaging';
import type { VoucherStageKey } from '@/types/cdp';
import { voucherStageLabel, voucherStageTone } from '@/vouchers';

/**
 * The Wallet Preview (CDP prototype v1.1 `voucher-model.js` `walletCard`; D p.06): the Voucher as a Member sees it in
 * the Mobile App, a ticket on a quiet ground. The Tenant's mark and name, the Voucher's name and its offer, a dashed
 * tear, then its terms and the button a Member taps: Use, or Paused or Ended when it cannot be used. No kind badge, as
 * the Member never sees one. The stage chip sits at the card's right once the Voucher has one.
 *
 * The Voucher page shows it beside Ready to Issue and its Terms; Edit Terms and the builder beside their work, as the
 * terms are typed.
 */
const props = defineProps<{
    /** The Voucher's name as typed; "Untitled voucher" while empty. */
    name: string;
    /** The offer in words (`discountText`), null until one is chosen. */
    benefit: string | null;
    /** Its terms in one line (`walletTerms`). */
    terms: string;
    /** Its stage, for the chip and the button; null for a Voucher not saved yet. */
    stage?: VoucherStageKey | null;
}>();

const brand = useBrand();

/** The brand's mark: the first letter of each of its first two words, as the app's ticket draws it ("HH"). */
const mark = computed(() =>
    brand.value
        .split(/\s+/)
        .filter((word) => word !== '')
        .slice(0, 2)
        .map((word) => Array.from(word)[0])
        .join('')
        .toUpperCase(),
);

const title = computed(() => props.name.trim());
const off = computed(() => props.stage === 'paused' || props.stage === 'ended');
const cta = computed(() => (props.stage === 'ended' ? __('Ended') : props.stage === 'paused' ? __('Paused') : __('Use')));
</script>

<template>
    <Panel :title="__('Wallet Preview')" :description="__('How members see it in the Mobile App')" panel-class="wallet-preview" data-test="wallet-preview">
        <template v-if="stage" #actions>
            <span class="status-chip" :class="voucherStageTone(stage)" data-test="wallet-stage">{{ voucherStageLabel(stage) }}</span>
        </template>

        <div class="wv-stage">
            <div class="wv-ticket">
                <div class="wv-top">
                    <span class="wv-brand" data-test="wallet-brand"><span class="wv-mark" aria-hidden="true">{{ mark }}</span>{{ brand }}</span>
                    <p class="wv-title" :class="{ 'is-empty': !title }" data-test="wallet-title">{{ title || __('Untitled voucher') }}</p>
                    <p class="wv-ben" :class="{ 'is-empty': !benefit }" data-test="wallet-offer">{{ benefit || __('Choose an offer to preview') }}</p>
                </div>
                <div class="wv-seam" aria-hidden="true" />
                <div class="wv-foot">
                    <span class="wv-terms" data-test="wallet-terms">{{ terms }}</span>
                    <span class="wv-cta" :class="{ 'is-off': off }" aria-hidden="true" data-test="wallet-cta">{{ cta }}</span>
                </div>
            </div>
        </div>
    </Panel>
</template>
