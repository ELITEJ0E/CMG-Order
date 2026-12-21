<script setup lang="ts">
import { computed, inject } from 'vue';
import type { StepKey } from '@/campaignBuilder';
import { BUILDER, daypartLabel, goalOf, isSelfPromote, judgedOn, outletsText, placeLabel, readinessChecks, stepLabel, stepOfField, whenText } from '@/campaignBuilder';
import FixRows from '@/components/campaigns/builder/FixRows.vue';
import ReadinessCard from '@/components/campaigns/builder/ReadinessCard.vue';
import { __, formatMoney, formatNumber } from '@/i18n';
import { sendChannelLabel } from '@/messaging';
import { voucherTypeName } from '@/vouchers';

/**
 * The last step, Review (`stepReview`): what is still missing, each a row that opens its step; Pre-Send Readiness
 * (`checks`), the checks a send makes, one row each; then a row per step with its Edit. A self-promote Campaign has no
 * readiness checks, since nothing is messaged.
 */
const { plan, page, reach, problems, template, steps, go, segments, vouchers } = inject(BUILDER)!;

const promo = computed(() => isSelfPromote(plan.goal));
const goal = computed(() => goalOf(plan.goal));
const segment = computed(() => segments.value.find((one) => one.id === plan.segment_id) ?? null);
const voucher = computed(() => vouchers.value?.find((one) => one.id === plan.voucher_id) ?? null);

const fixes = computed(() =>
    Object.entries(problems.value).map(([field, message]) => ({ field, message, step: stepOfField(field, plan.goal) })),
);

const checks = computed(() => readinessChecks(plan, reach.value, page.today));

type Row = { key: string; value: string; sub?: string; step: StepKey };

const goalSub = computed(() => {
    const parts = [__('Tracks :what.', { what: judgedOn(goal.value.judge) })];

    if (plan.goal === 'quiet_time') {
        parts.push(plan.details.hours_from ? __('Custom hours.') : `${plan.details.dayparts.map(daypartLabel).join(', ')}.`);
    }

    if (plan.goal === 'one_outlet' && plan.details.outlet) {
        parts.push(`${plan.details.outlet}.`);
    }

    return parts.join(' ');
});

const rows = computed<Row[]>(() => {
    if (promo.value) {
        return [
            { key: __('Goal'), value: goal.value.name, sub: goalSub.value, step: 'goal' },
            { key: __('Voucher'), value: voucher.value?.name ?? __('Not set'), step: 'offer' },
            { key: __('Promoted On'), value: plan.places.map(placeLabel).join(', ') || __('Not set'), step: 'where' },
            {
                key: __('Promotion Spend'),
                value: plan.promotion_spend ? formatMoney(Math.round(Number(plan.promotion_spend) * 100), 'MYR') : __('None yet'),
                sub: plan.promotion_spend ? undefined : __('Add it later on the campaign\'s page.'),
                step: 'where',
            },
        ];
    }

    const figures = reach.value;
    const message = plan.channels.map((channel) => __(':channel, about :count', { channel: sendChannelLabel(channel), count: formatNumber(figures?.by[channel] ?? 0) })).join('; ');
    const messageSub = [
        plan.channels.includes('whatsapp') ? __('Template: :name.', { name: template.value?.name ?? __('Not set') }) : null,
        figures && plan.voucher_id !== null && plan.channels.includes('sms') && figures.smsNoApp > 0
            ? __('About :count SMS members without the Mobile App get the text with no voucher.', { count: formatNumber(figures.smsNoApp) })
            : null,
    ].filter(Boolean).join(' ');

    return [
        { key: __('Goal'), value: goal.value.name, sub: goalSub.value, step: 'goal' },
        { key: __('Who'), value: __(':count members', { count: formatNumber(figures?.will ?? 0) }), sub: segment.value ? __(':segment (:outlets)', { segment: segment.value.name, outlets: outletsText(plan, page.outlets) }) : undefined, step: 'who' },
        ...(plan.goal === 'announcement'
            ? []
            : [{ key: __('Offer'), value: voucher.value?.name ?? __('No voucher: message only'), sub: voucher.value?.type ? voucherTypeName(voucher.value.type) : undefined, step: 'offer' as StepKey }]),
        { key: __('Message'), value: message || __('Not set'), sub: messageSub || undefined, step: 'message' },
        { key: __('When'), value: whenText(plan), sub: plan.details.occasion ? __('Occasion: :name', { name: __(plan.details.occasion) }) : undefined, step: 'when' },
        { key: __('Cost'), value: __(':cost to send', { cost: formatMoney(figures?.cost ?? 0, 'MYR') }), sub: __('At most, as Members are messaged. Excludes Discount Given.'), step: 'message' },
    ];
});
</script>

<template>
    <div class="tsec-review flex flex-col gap-4" data-test="review">
        <FixRows :fixes="fixes" :steps="steps" :label="stepLabel" @go="go" />

        <ReadinessCard v-if="checks.length" :checks="checks">
            <template #tick>
                <label class="chk"><input v-model="plan.leave_out_recent" type="checkbox" data-test="leave-out-recent" />{{ __('Exclude recently messaged members') }}</label>
            </template>
        </ReadinessCard>

        <dl class="review-box" data-test="review-rows">
            <div v-for="row in rows" :key="row.key" class="review-row rv-row">
                <dt class="review-k">{{ row.key }}</dt>
                <dd class="rv-v">
                    <b>{{ row.value }}</b>
                    <span v-if="row.sub" class="rv-s">{{ row.sub }}</span>
                </dd>
                <button type="button" class="lnk-btn" :data-test="`edit-${row.step}`" @click="go(row.step)">{{ __('Edit') }}</button>
            </div>
        </dl>
    </div>
</template>
