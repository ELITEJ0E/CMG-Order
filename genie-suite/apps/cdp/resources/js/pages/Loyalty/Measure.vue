<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { changeOf } from '@/change';
import type { Better } from '@/change';
import AnalyticsEmpty from '@/components/analytics/AnalyticsEmpty.vue';
import PeriodPicker from '@/components/analytics/PeriodPicker.vue';
import type { TrendLine } from '@/components/charts/TrendChart.vue';
import CashUsesDrawer from '@/components/loyalty/CashUsesDrawer.vue';
import CompareToggles from '@/components/measure/CompareToggles.vue';
import { useCompareWith } from '@/components/measure/compareWith';
import MeasureBreakdownCard from '@/components/measure/MeasureBreakdownCard.vue';
import type { BreakdownRow, BreakdownTab } from '@/components/measure/MeasureBreakdownCard.vue';
import MeasureTrendCard from '@/components/measure/MeasureTrendCard.vue';
import Panel from '@/components/page/Panel.vue';
import { __, formatDate, formatMoney, formatMoneyCompact, formatNumber, formatShare } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import { orderChannelLabel } from '@/loyalty';
import { comparisonColumnName, comparisonLegend, comparisonLine, periodSearch, withPeriod } from '@/periodScope';
import { countAxis, intervalSteps, periodPoints, pointsLabel } from '@/trend';
import type { AnalyticsBase, LoyaltyFigure, LoyaltyMeasure, LoyaltyMeasureReading, LoyaltyMeasureTier, LoyaltyTerms, SharedProps } from '@/types/cdp';

/**
 * A Loyalty Performance figure's page (CDP v1.1 gaps W10; prototype v1.1 `points-issued.html`, `points-used.html`,
 * `points-expired.html`, `points-outstanding.html`, `estimated-liability.html`, `redemption-rate.html`,
 * `redeeming-members.html`), opened from its card (Redemption Rate and Redeeming Members from the search): the
 * figure's trend against the period before, beside the figures the prototype sets it by, then its breakdowns. Points
 * Used's Points to cash opens the Cash Uses drawer, its Points to voucher the Rewards. The figures are Loyalty
 * Performance's, by the same rules; a tier is the Members on it on the as-of date. Totals only, never a Member.
 */
const props = defineProps<
    AnalyticsBase & {
        measure: LoyaltyMeasure;
        enabled: boolean;
        /** Loyalty Rules, for loyalty.configure. */
        settingsHref: string | null;
        terms?: LoyaltyTerms;
        performance?: LoyaltyMeasureReading | null;
    }
>();

const page = usePage<SharedProps>();

const money = (sen: number): string => formatMoney(sen, 'MYR');
const moneyAxis = (sen: number): string => formatMoneyCompact(sen, 'MYR');

type Unit = 'points' | 'money' | 'rate' | 'members';

const UNITS: Record<Unit, { format: (value: number) => string; axis: (value: number) => string }> = {
    points: { format: formatNumber, axis: countAxis },
    money: { format: money, axis: moneyAxis },
    // The prototype's Redemption Rate prints one decimal on its axis too.
    rate: { format: formatShare, axis: formatShare },
    members: { format: formatNumber, axis: countAxis },
};

type Part = 'channel' | 'reward' | 'tier';

/** A flow compares with the period before; a stock with the day before it. */
type Kind = 'flow' | 'stock';

type Definition = {
    label: string;
    unit: Unit;
    kind: Kind;
    better: Better;
    /** Its breakdown's tabs, the prototype's `breakdowns`. */
    parts: Part[];
    /** The breakdown's figure column (`bd.measure`). */
    column: string;
    /** The figures its trend can be set beside, in points; `left` on the figure's own axis, else the right (the prototype's `scale`). */
    compares: { key: LoyaltyFigure; left?: boolean }[];
    empty: string;
};

const MEASURES = computed<Record<LoyaltyMeasure, Definition>>(() => ({
    issued: {
        label: __('Points Issued'),
        unit: 'points',
        kind: 'flow',
        better: 'higher',
        parts: ['channel', 'tier'],
        column: __('Points Issued'),
        compares: [{ key: 'used' }],
        empty: __('No points were issued in the chosen dates.'),
    },
    used: {
        label: __('Points Used'),
        unit: 'points',
        kind: 'flow',
        better: 'higher',
        parts: ['reward', 'tier'],
        column: __('Points Used'),
        compares: [{ key: 'issued' }, { key: 'expired' }],
        empty: __('No points were used in the chosen dates.'),
    },
    expired: {
        label: __('Points Expired'),
        unit: 'points',
        kind: 'flow',
        better: 'lower',
        parts: ['tier'],
        column: __('Points Expired'),
        compares: [
            { key: 'used', left: true },
            { key: 'issued', left: true },
        ],
        empty: __('No points expired in the chosen dates.'),
    },
    outstanding: {
        label: __('Points Outstanding'),
        unit: 'points',
        kind: 'stock',
        // As its card on Loyalty Performance: points held are a liability (deviations, call W10).
        better: 'lower',
        parts: ['tier'],
        column: __('Points Held'),
        compares: [{ key: 'issued' }, { key: 'used' }],
        empty: __('Members held no points in the chosen dates.'),
    },
    liability: {
        label: __('Estimated Liability'),
        unit: 'money',
        kind: 'stock',
        better: 'lower',
        parts: ['tier'],
        column: __('Estimated Liability'),
        compares: [],
        empty: __('Members held no points in the chosen dates.'),
    },
    rate: {
        label: __('Redemption Rate'),
        unit: 'rate',
        kind: 'flow',
        better: 'higher',
        parts: ['tier'],
        column: __('Redemption Rate'),
        compares: [],
        empty: __('No points were issued in the chosen dates, so there is no redemption rate.'),
    },
    redeeming: {
        label: __('Redeeming Members'),
        unit: 'members',
        kind: 'flow',
        better: 'higher',
        parts: ['tier'],
        column: __('Members'),
        compares: [{ key: 'used' }],
        empty: __('No members spent points in the chosen dates.'),
    },
}));

const COMPARES: Record<LoyaltyFigure, string> = {
    issued: __('Points Issued'),
    used: __('Points Used'),
    expired: __('Points Expired'),
    outstanding: __('Points Outstanding'),
    liability: __('Estimated Liability'),
};

const PARTS: Record<Part, { tab: string; column: string; fixed: boolean }> = {
    channel: { tab: __('Order Channels'), column: __('Order Channel'), fixed: false },
    reward: { tab: __('Reward Types'), column: __('Reward Type'), fixed: true },
    tier: { tab: __('Tiers'), column: __('Tier'), fixed: true },
};

const definition = computed(() => {
    const own = MEASURES.value[props.measure];

    return { ...own, format: UNITS[own.unit].format, axisLabel: UNITS[own.unit].axis };
});
const reading = computed(() => props.performance ?? null);

/** Back to Loyalty Performance over the same dates. */
const backHref = computed(() => `/loyalty/analytics${periodSearch(props.period?.query ?? {})}`);

// ---- The trend: the figure and its change, then the line against the period before.

const nowValue = computed<number | null>(() => {
    const current = reading.value;

    return current === null ? null : (current.now[props.measure] ?? null);
});

/** A flow's in the period before; a stock's on the day before the period. */
const wasValue = computed<number | null>(() => {
    const current = reading.value;

    if (current === null) {
        return null;
    }

    if (props.measure === 'outstanding' || props.measure === 'liability') {
        return current.before?.[props.measure] ?? null;
    }

    return current.was?.[props.measure] ?? null;
});

const figure = computed(() => (nowValue.value === null ? '—' : definition.value.format(nowValue.value)));
const change = computed(() => changeOf(nowValue.value, wasValue.value, { better: definition.value.better, rate: props.measure === 'rate' }));
// As Loyalty Performance's cards: a stock is the period's last day's.
const against = computed(() => (props.period ? comparisonLine(props.period) : undefined));
const note = computed(() => (definition.value.kind === 'stock' && props.period ? __('on :date', { date: formatDate(props.period.end) }) : __('in the chosen dates')));

const empty = computed(() => {
    const current = reading.value;

    if (current === null) {
        return null;
    }

    if (props.measure === 'rate') {
        return current.now.issued === 0 ? definition.value.empty : null;
    }

    const values = current.series[props.measure] ?? [];

    return values.every((value) => !value) && !wasValue.value ? definition.value.empty : null;
});

// ---- Compare with: the figures it can be set beside, each in points.

const { ticked, tick, figureColor } = useCompareWith<LoyaltyFigure>();

const options = computed(() => definition.value.compares.map((compare) => ({ key: compare.key, label: COMPARES[compare.key], color: figureColor(compare.key) })));

const lines = computed<TrendLine[]>(() => {
    const current = reading.value;

    if (current === null) {
        return [];
    }

    const { format, label } = definition.value;
    // On the figure's axis (`left`), or together on the right: the prototype's compares read on a right scale unless it says otherwise.
    const beside = definition.value.compares
        .filter((compare) => ticked.value.includes(compare.key))
        .map((compare) => ({
            key: `figure:${compare.key}`,
            label: COMPARES[compare.key],
            color: figureColor(compare.key),
            values: current.series[compare.key],
            format: formatNumber,
            scale: compare.left ? 'figure' : 'beside',
            axis: countAxis,
        }));

    return [
        {
            key: props.measure,
            label,
            color: 'var(--series-1)',
            values: current.series[props.measure] ?? [],
            previous: current.previous?.[props.measure] ?? undefined,
            format,
            scale: 'figure',
        },
        ...beside,
    ];
});

// ---- The breakdown: a tab a part, each part's figure in both periods.

const parts = computed<Part[]>(() => definition.value.parts.filter((value) => reading.value?.breakdown[value] !== undefined));
const part = ref<Part>(parts.value[0] ?? 'tier');
const tabs = computed<BreakdownTab<Part>[]>(() => parts.value.map((value) => ({ value, label: PARTS[value].tab, fixed: PARTS[value].fixed })));

const cashOpen = ref(false);
const rewards = computed(() => page.props.nav.vouchers);

/** A tier's figure: a flow in the period and the period before, a stock at the period's end and on the day before. */
function tierRow(tier: LoyaltyMeasureTier): BreakdownRow {
    const row = { key: tier.key, name: tier.label };

    switch (props.measure) {
        case 'outstanding':
        case 'liability':
            return { ...row, value: tier.now[props.measure], previous: tier.before?.[props.measure] ?? null };
        case 'rate': {
            const rateOf = (used: number, issued: number): number | null => (issued === 0 ? null : used / issued);

            return {
                ...row,
                value: rateOf(tier.now.used, tier.now.issued),
                previous: tier.was === null ? null : rateOf(tier.was.used, tier.was.issued),
                weight: tier.now.issued,
            };
        }
        default:
            return { ...row, value: tier.now[props.measure], previous: tier.was?.[props.measure] ?? null };
    }
}

const rows = computed<BreakdownRow[]>(() => {
    const breakdown = reading.value?.breakdown;

    if (!breakdown) {
        return [];
    }

    switch (part.value) {
        case 'channel':
            return (breakdown.channel ?? []).flatMap((row) =>
                row.now === 0 ? [] : [{ key: row.key || 'none', name: row.key === '' ? __('Not on an Order') : orderChannelLabel(row.key), value: row.now, previous: row.was }],
            );
        case 'reward':
            return (breakdown.reward ?? []).map((row) =>
                row.key === 'cash'
                    ? { key: row.key, name: __('Points to cash'), value: row.now, previous: row.was, action: () => (cashOpen.value = true) }
                    : { key: row.key, name: __('Points to voucher'), value: row.now, previous: row.was, href: rewards.value ? withPeriod('/rewards', props.period?.query ?? null) : null },
            );
        case 'tier':
            return breakdown.tier.map(tierRow);
    }

    return [];
});

const compared = computed(() => (definition.value.kind === 'stock' ? reading.value?.before !== null : reading.value?.was !== null));
</script>

<template>
    <CdpLayout :title="definition.label" :back-href="backHref">
        <Panel v-if="!enabled">
            <div class="empty-state" data-test="loyalty-off">
                <b>{{ __('Loyalty is off for :tenant', { tenant: page.props.auth.tenantName ?? '' }) }}</b>
                <p>{{ __('Turn the programme on to see its points and tiers here.') }}</p>
                <Link v-if="settingsHref" :href="settingsHref" class="page-btn page-btn--sm" data-test="loyalty-settings-link">{{ __('Loyalty Rules') }}</Link>
            </div>
        </Panel>

        <AnalyticsEmpty v-else-if="unavailable || !period || !asOf || !firstOrderOn || !reading" :unavailable="unavailable" />

        <template v-else>
            <PeriodPicker :period="period" :first-order-on="firstOrderOn" :as-of="asOf" compare />

            <MeasureTrendCard
                :previous-label="comparisonLegend(period)"
                :measure="definition.label"
                :figure="figure"
                :change="change"
                :against="against"
                :note="note"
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
                :value-label="definition.column"
                :tabs="tabs"
                :column="PARTS[part].column"
                :noun="PARTS[part].tab"
                :rows="rows"
                :format="definition.format"
                :better="definition.better"
                :rate="measure === 'rate'"
                :weight="measure === 'rate' ? { label: __('Points Issued'), format: formatNumber } : null"
                :compared="compared"
            />

            <CashUsesDrawer v-if="reading.breakdown.reward" v-model:open="cashOpen" :query="period.query" />
        </template>
    </CdpLayout>
</template>
