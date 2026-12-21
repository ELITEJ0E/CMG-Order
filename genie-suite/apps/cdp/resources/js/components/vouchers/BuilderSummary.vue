<script setup lang="ts">
import { IconChevronRight } from '@tabler/icons-vue';
import { computed } from 'vue';
import Panel from '@/components/page/Panel.vue';
import { __, formatDate, formatNumber } from '@/i18n';
import type { VoucherTerms, VoucherValidityMode } from '@/types/cdp';
import { isLineKind, orderTypesOf, ringgitText, usesPeriodLabel, validityText, voucherTypeLabel, whenText } from '@/vouchers';

/**
 * The Voucher builder's Summary (CDP prototype v1.1 `voucher-builder.html` `summary()`; D p.06): a row for each step
 * before Review, Offer, Eligibility, Schedule, Limits and Distribution, each with its completion dot, green once the
 * step has what it needs, amber when one visited still lacks something, blue on the open step, and each opening its
 * step. The header counts the steps set. The offer leads with what it gives, then its type; Eligibility who can use it,
 * then its outlets and order types once opened; Limits read in plain words ("1 use per member", "Min. RM 40, Cap 500,
 * 30/day, Stackable").
 */
export type StepDot = 'done' | 'miss' | '';

const props = defineProps<{
    /** The terms as they would be saved. */
    terms: VoucherTerms | null;
    /** The offer in words (`discountText`), null until it has a value. */
    offer: string | null;
    name: string;
    validity: { mode: VoucherValidityMode; days: number | null };
    /** The caps as numbers, null for none (or for one not yet a number). */
    caps: { total: number | null; perMember: number | null; perOutletDaily: number | null };
    /** The open step: 0 Offer, 1 Eligibility, 2 Schedule, 3 Limits, 4 Distribution, 5 Review. */
    current: number;
    /** The five steps' dots: done when the step is complete, miss when visited and not. */
    dots: StepDot[];
    /** Whether Eligibility has been opened (or the Voucher saved): it reads "Not set" till then, as v1.1's. */
    eligibilitySeen: boolean;
    /** Who can use it in words (v1.1 `whoText`), null for tiers or Segments with none chosen. */
    who: string | null;
    /** How many outlets there are to choose from, for "3 of 12 outlets". */
    outletTotal: number;
    /** Whether Limits has been opened (or the Voucher saved): its untouched defaults read "Default limit" till then. */
    limitsSeen: boolean;
    /** How Members get it, once chosen. */
    distribution: string | null;
    /** Under it, what the way needs (v1.1 `distRow`): Redeem with Points' price and redemptions per Member. */
    distributionSub?: string;
}>();

const emit = defineEmits<{ go: [step: number] }>();

type Row = { key: string; value: string | null; sub: string; warn?: boolean };

const offerRow = computed((): Row => {
    const terms = props.terms;
    const named = props.name.trim() !== '';

    return {
        key: __('Offer'),
        value: props.offer,
        sub: props.offer && terms ? (named ? voucherTypeLabel({ kind: terms.kind, terms }) : __('Add a voucher name')) : '',
        warn: props.offer !== null && !named && props.current !== 0,
    };
});

const eligibilityRow = computed((): Row => {
    const terms = props.terms;
    const touched =
        props.eligibilitySeen ||
        props.current === 1 ||
        (terms ? orderTypesOf(terms.order_types) !== null : false) ||
        (terms?.outlet_ids ?? null) !== null ||
        (terms?.who_can_use ?? 'all') !== 'all';

    if (!touched) {
        return { key: __('Eligibility'), value: null, sub: '' };
    }

    const outlets = terms?.outlet_ids ?? null;

    return {
        key: __('Eligibility'),
        value: props.who,
        sub: [
            // v1.1's rail: All outlets, "3 of 12 outlets", or No outlets chosen under Choose Outlets.
            outlets === null
                ? __('All outlets')
                : outlets.length === 0
                  ? __('No outlets chosen')
                  : __(':count of :total outlets', { count: formatNumber(outlets.length), total: formatNumber(props.outletTotal) }),
            // v1.1's rail asks for order types until one is ticked; none kept (null) is every type.
            (terms ? orderTypesOf(terms.order_types) : null) ?? __('pick order types'),
        ].join(', '),
    };
});

const scheduleRow = computed((): Row => {
    const terms = props.terms;

    const untilPaused = props.validity.mode === 'until_paused';

    // Until Paused (Direct to Wallet) has a first day only.
    if (!terms?.valid_from || (!terms.valid_until && !untilPaused)) {
        return { key: __('Schedule'), value: null, sub: '' };
    }

    // v1.1's rail: the days a copy lasts, then when it can be used (`whenText`).
    const parts = [validityText(props.validity), whenText(terms)].filter(Boolean);

    return {
        key: __('Schedule'),
        value: terms.valid_until ? __(':from to :until', { from: formatDate(terms.valid_from), until: formatDate(terms.valid_until) }) : __('From :from', { from: formatDate(terms.valid_from) }),
        sub: parts.join(', '),
    };
});

const limitsRow = computed((): Row => {
    const terms = props.terms;
    const caps = props.caps;
    const uses = terms?.uses_per_member ?? null;
    const value =
        uses === null
            ? __('Unlimited uses')
            : terms?.uses_period === 'total' || !terms
              ? uses === 1
                  ? __('1 use per member')
                  : __(':count uses per member', { count: formatNumber(uses) })
              : uses === 1
                ? __('1 use :period', { period: usesPeriodLabel(terms.uses_period) })
                : __(':count uses :period', { count: formatNumber(uses), period: usesPeriodLabel(terms.uses_period) });
    const parts = [
        // Money off's Minimum Spend (v1.1 `MONEY_OFF`): a Free item's Minimum Subtotal is in its offer.
        terms && terms.kind !== 'cash' && !isLineKind(terms.kind) && terms.min_spend > 0 ? __('Min. :amount', { amount: ringgitText(terms.min_spend) }) : null,
        caps.total === null ? null : __('Cap :count', { count: formatNumber(caps.total) }),
        caps.perMember === null ? null : caps.perMember === 1 ? __('1 copy per member') : __(':count copies per member', { count: formatNumber(caps.perMember) }),
        caps.perOutletDaily === null ? null : __(':count/day', { count: formatNumber(caps.perOutletDaily) }),
        terms?.stackable ? __('Stackable') : null,
    ].filter(Boolean);

    return { key: __('Limits'), value, sub: parts.length ? parts.join(', ') : props.limitsSeen ? __('No cap') : __('Default limit') };
});

const distributionRow = computed((): Row => ({ key: __('Distribution'), value: props.distribution, sub: props.distributionSub ?? '' }));

const rows = computed(() => [offerRow.value, eligibilityRow.value, scheduleRow.value, limitsRow.value, distributionRow.value]);

const set = computed(() => props.dots.filter((dot) => dot === 'done').length);

/** A row's dot: done or missing as its step stands, else on for the open step. */
const dot = (index: number): string => props.dots[index] || (index === props.current ? 'on' : '');
</script>

<template>
    <Panel :title="__('Summary')" data-test="summary">
        <template #actions>
            <span class="lf-prog" :class="{ done: set === rows.length }" data-test="summary-progress">
                {{ set === rows.length ? __('All :count set', { count: rows.length }) : __(':set of :count set', { set, count: rows.length }) }}
            </span>
        </template>

        <div class="lf-rows lf-steps">
            <button
                v-for="(row, index) in rows"
                :key="row.key"
                type="button"
                class="lf-r"
                :class="{ on: index === current }"
                :title="__('Go to :step', { step: row.key })"
                :aria-current="index === current ? 'step' : undefined"
                :data-dot="dot(index) || undefined"
                :data-test="`summary-step-${index + 1}`"
                @click="emit('go', index)"
            >
                <span class="lf-kl">
                    <span class="lf-dot" :class="dot(index)" aria-hidden="true" />
                    <span class="lf-k">{{ row.key }}</span>
                </span>
                <span class="lf-vr">
                    <span class="lf-v" :class="{ na: row.value === null }">
                        {{ row.value ?? __('Not set') }}
                        <span v-if="row.sub" class="lf-s" :class="{ 'lf-swarn': row.warn }">{{ row.sub }}</span>
                    </span>
                    <IconChevronRight class="lf-chev" :size="14" aria-hidden="true" />
                </span>
            </button>
        </div>

        <slot />
    </Panel>
</template>
