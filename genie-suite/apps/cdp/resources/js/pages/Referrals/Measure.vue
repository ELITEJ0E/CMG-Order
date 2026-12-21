<script setup lang="ts">
import { computed, ref } from 'vue';
import { changeOf } from '@/change';
import AnalyticsEmpty from '@/components/analytics/AnalyticsEmpty.vue';
import PeriodPicker from '@/components/analytics/PeriodPicker.vue';
import type { TrendLine } from '@/components/charts/TrendChart.vue';
import CompareToggles from '@/components/measure/CompareToggles.vue';
import { useCompareWith } from '@/components/measure/compareWith';
import MeasureBreakdownCard from '@/components/measure/MeasureBreakdownCard.vue';
import type { BreakdownRow, BreakdownTab } from '@/components/measure/MeasureBreakdownCard.vue';
import MeasureTrendCard from '@/components/measure/MeasureTrendCard.vue';
import EmptyCard from '@/components/page/EmptyCard.vue';
import { __, formatMoney, formatMoneyCompact, formatNumber } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import { comparisonColumnName, comparisonLegend, comparisonLine, periodSearch } from '@/periodScope';
import { salesChannelLabel } from '@/segments';
import { countAxis, intervalSteps, periodPoints, pointsLabel } from '@/trend';
import type { AnalyticsBase, ReferralMeasureFigure, ReferralMeasurePart, ReferralMeasureReading, ReferralOverviewFigure } from '@/types/cdp';

/**
 * A Referral Performance figure's page (CDP hi-fi v1.0 `invites-sent.html`, `signed-up.html`,
 * `successful-referrals.html`, `referral-vouchers-used.html`, `referred-sales.html`; D5), opened from its card (Invites
 * Sent from the funnel's first step): the figure's trend against the period before, beside the figure the prototype
 * sets it by, then its breakdown. The figures are Referral Performance's, by the same rules.
 */
const props = defineProps<
    AnalyticsBase & {
        measure: ReferralOverviewFigure;
        hasReferrals: boolean;
        performance: ReferralMeasureReading | null;
        /** Whether the rules reward a side with a Voucher, for Referral Vouchers Issued. */
        givesVouchers: boolean;
        outletNames: Record<string, string>;
    }
>();

const money = (sen: number): string => formatMoney(sen, 'MYR');
const moneyAxis = (sen: number): string => formatMoneyCompact(sen, 'MYR');

// Successful Referrals split by the outlet of the friend's first order that qualified, as the prototype names it.
const PARTS = computed<Record<ReferralMeasurePart, { tab: string; column: string; fixed?: boolean }>>(() => ({
    tier: { tab: __('Referrer Tiers'), column: __('Referrer Tier'), fixed: true },
    outlet: props.measure === 'successful' ? { tab: __('First Order Outlets'), column: __('First Order Outlet') } : { tab: __('Outlets'), column: __('Outlet') },
    channel: { tab: __('Order Channels'), column: __('Order Channel') },
}));

type Definition = {
    label: string;
    format: (value: number) => string;
    axisLabel: (value: number) => string;
    /** Its breakdown's tabs, the prototype's. */
    parts: ReferralMeasurePart[];
    /** The figures its trend can be set beside, the prototype's `compares`. */
    compares: { key: ReferralMeasureFigure; label: string }[];
    empty: string;
};

const MEASURES = computed<Record<ReferralOverviewFigure, Definition>>(() => ({
    invites: {
        label: __('Invites Sent'),
        format: formatNumber,
        axisLabel: countAxis,
        parts: ['tier'],
        compares: [],
        empty: __('No invites were sent in the chosen dates.'),
    },
    signedUp: {
        label: __('Signed Up'),
        format: formatNumber,
        axisLabel: countAxis,
        parts: ['tier'],
        compares: [{ key: 'invites', label: __('Invites Sent') }],
        empty: __('No friends signed up with a code in the chosen dates.'),
    },
    successful: {
        label: __('Successful Referrals'),
        format: formatNumber,
        axisLabel: countAxis,
        parts: ['outlet'],
        compares: [{ key: 'signedUp', label: __('Signed Up') }],
        empty: __('No referrals were rewarded in the chosen dates.'),
    },
    vouchersUsed: {
        label: __('Referral Vouchers Used'),
        format: formatNumber,
        axisLabel: countAxis,
        parts: ['channel'],
        compares: props.givesVouchers ? [{ key: 'issued', label: __('Referral Vouchers Issued') }] : [],
        empty: __('No referral vouchers were used in the chosen dates.'),
    },
    sales: {
        label: __('Sales from Referred Members'),
        format: money,
        axisLabel: moneyAxis,
        parts: ['channel', 'outlet'],
        compares: [{ key: 'discount', label: __('Referral Discount Given') }],
        empty: __('Referred members spent nothing in the chosen dates.'),
    },
}));

const definition = computed(() => MEASURES.value[props.measure]);
const reading = computed(() => props.performance);

/** Back to Referral Performance over the same dates. */
const backHref = computed(() => `/referrals${periodSearch(props.period?.query ?? {})}`);

// ---- The trend: the figure and its change, then the line against the period before.

const figure = computed(() => (reading.value ? definition.value.format(reading.value.now[props.measure]) : '—'));
const change = computed(() => changeOf(reading.value?.now[props.measure] ?? null, reading.value?.before?.[props.measure] ?? null, { better: 'higher' }));
const against = computed(() => (props.period ? comparisonLine(props.period) : undefined));
const empty = computed(() => (reading.value && reading.value.now[props.measure] === 0 && (reading.value.before?.[props.measure] ?? 0) === 0 ? definition.value.empty : null));

/** The ticked figures, in the order ticked, each keeping its colour slot. */
const { ticked, tick, figureColor } = useCompareWith<ReferralMeasureFigure>();

const options = computed(() => definition.value.compares.map((compare) => ({ key: compare.key, label: compare.label, color: figureColor(compare.key) })));

const lines = computed<TrendLine[]>(() => {
    const current = reading.value;

    if (current === null) {
        return [];
    }

    const { format } = definition.value;
    // What a figure is set beside is in its own unit: Referral Discount Given is money, as sales are.
    const beside = definition.value.compares
        .filter((compare) => ticked.value.includes(compare.key))
        .map((compare) => ({ key: compare.key, label: compare.label, color: figureColor(compare.key), values: current.series[compare.key], format }));

    return [
        {
            key: props.measure,
            label: definition.value.label,
            color: 'var(--series-1)',
            values: current.series[props.measure],
            previous: current.previous?.[props.measure] ?? undefined,
            format,
        },
        ...beside,
    ];
});

// ---- The breakdown: a tab a part, each part's figure in both periods.

const part = ref<ReferralMeasurePart>(MEASURES.value[props.measure].parts[0]);
const tabs = computed<BreakdownTab<ReferralMeasurePart>[]>(() => definition.value.parts.map((value) => ({ value, label: PARTS.value[value].tab, fixed: PARTS.value[value].fixed })));

function nameOf(key: string): string {
    switch (part.value) {
        case 'tier':
            return key === '' ? __('No tier yet') : (reading.value?.tiers.find((tier) => tier.code === key)?.name ?? key);
        case 'outlet':
            return key === '' ? __('Not known') : (props.outletNames[key] ?? key);
        case 'channel':
            return key === '' ? __('Not known') : salesChannelLabel(key);
    }
}

const rows = computed<BreakdownRow[]>(() =>
    (reading.value?.breakdown[part.value] ?? []).flatMap((row): BreakdownRow[] =>
        // A tier keeps its row at nought, as the prototype's fixed set; an outlet or channel with none drops out.
        row.now === 0 && !PARTS.value[part.value].fixed ? [] : [{ key: row.key, name: nameOf(row.key), value: row.now, previous: row.before }],
    ),
);
</script>

<template>
    <CdpLayout :title="definition.label" :back-href="backHref">
        <EmptyCard v-if="!hasReferrals" :title="__('No referrals yet')" :line="__('Referral Performance fills in once members invite friends.')" data-test="no-referrals" />

        <AnalyticsEmpty v-else-if="unavailable || !period || !asOf || !firstOrderOn || !reading" :unavailable="unavailable" />

        <template v-else>
            <PeriodPicker :period="period" :first-order-on="firstOrderOn" :as-of="asOf" compare />

            <MeasureTrendCard
                :previous-label="comparisonLegend(period)"
                :measure="definition.label"
                :figure="figure"
                :change="change"
                :against="against"
                :note="__('in the chosen dates')"
                :points="periodPoints(period)"
                :label-steps="intervalSteps(period.interval)"
                :lines="lines"
                :axis-label="definition.axisLabel"
                :label="pointsLabel(definition.label, period.interval)"
                :empty="empty"
            >
                <template v-if="options.length > 0" #compare>
                    <CompareToggles :model-value="ticked" :options="options" @update:model-value="tick" />
                </template>
            </MeasureTrendCard>

            <MeasureBreakdownCard
                v-model:tab="part"
                :previous-column="comparisonColumnName(period)"
                :measure="definition.label"
                :tabs="tabs"
                :column="PARTS[part].column"
                :noun="PARTS[part].tab"
                :rows="rows"
                :format="definition.format"
                :compared="reading.before !== null"
                :open="part === 'outlet'"
            />
        </template>
    </CdpLayout>
</template>
