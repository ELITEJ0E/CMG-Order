<script setup lang="ts">
import { computed } from 'vue';
import Panel from '@/components/page/Panel.vue';
import { __, formatMoney, formatMoneyWhole, formatNumber } from '@/i18n';
import type { VoucherTerms } from '@/types/cdp';
import { voucherCost } from '@/voucherCost';

/**
 * The builder's Estimated Cost (CDP prototype v1.1 `voucher-builder.html` `summary()`'s cost card), under its Summary
 * once the offer is set: Per Use with what it is worked out from, and Max Total, the total cap's copies each used once.
 * An offer with no known value per use (a percentage with no cap, bonus points) says its cost depends on the order,
 * with no Max Total (HITL 106, `voucherCost`); so does a line-level deal, which the items' prices on the order set. A promo Voucher's Max Total counts its own audience (v1.1 `whoGets`):
 * its unique codes, each used once, or the shared code's total cap of uses.
 */
const props = defineProps<{
    /** The terms as they would be saved, null until the offer has some. */
    terms: VoucherTerms | null;
    /** The most copies in total, null for no cap. */
    capTotal: number | null;
    /** Who Max Total counts in place of the total cap, e.g. 500 "single-use codes"; null for the total cap. */
    audience?: { n: number; who: string } | null;
    /** Each item's name by its ID, for a line-level deal's basis. */
    itemNames?: Record<string, string>;
}>();

const cost = computed(() => voucherCost(props.terms, props.audience ? props.audience.n : props.capTotal, props.itemNames));
</script>

<template>
    <Panel
        v-if="cost"
        :title="__('Estimated Cost')"
        :tooltip="__('The most it could cost: every copy given is used once, each taking off its full value. A percentage off counts at its cap.')"
        data-test="estimated-cost"
    >
        <div class="lf-hero">
            <div class="lf-t" data-test="cost-per-use">
                <span>{{ __('Per Use') }}</span>
                <b v-if="cost.perUse !== null" class="tabular-nums">{{ formatMoney(cost.perUse, 'MYR') }}</b>
                <b v-else class="lf-t-na">{{ __('Depends on the order') }}</b>
                <small>{{ cost.basis }}</small>
            </div>
            <div v-if="cost.perUse !== null" class="lf-t" data-test="cost-max-total">
                <span>{{ __('Max Total') }}</span>
                <b class="tabular-nums">{{ cost.maxTotal === null ? '—' : formatMoneyWhole(cost.maxTotal, 'MYR') }}</b>
                <small>{{
                    cost.maxTotal === null
                        ? __('Set a total cap')
                        : audience
                          ? `${formatNumber(audience.n)} ${audience.who}`
                          : __(':count vouchers, the total cap', { count: formatNumber(capTotal ?? 0) })
                }}</small>
            </div>
        </div>
    </Panel>
</template>
