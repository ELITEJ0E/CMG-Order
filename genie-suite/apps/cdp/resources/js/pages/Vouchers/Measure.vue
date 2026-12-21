<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { changeOf } from '@/change';
import type { Better } from '@/change';
import AnalyticsEmpty from '@/components/analytics/AnalyticsEmpty.vue';
import PeriodPicker from '@/components/analytics/PeriodPicker.vue';
import type { TrendLine } from '@/components/charts/TrendChart.vue';
import CompareToggles from '@/components/measure/CompareToggles.vue';
import { picksUrl, useCompareWith } from '@/components/measure/compareWith';
import MeasureBreakdownCard from '@/components/measure/MeasureBreakdownCard.vue';
import type { BreakdownRow } from '@/components/measure/MeasureBreakdownCard.vue';
import MeasureTrendCard from '@/components/measure/MeasureTrendCard.vue';
import ComparePicker from '@/components/page/ComparePicker.vue';
import EmptyCard from '@/components/page/EmptyCard.vue';
import { __, formatMoney, formatMoneyCompact, formatNumber, formatPercent, formatShare } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import { comparisonColumnName, comparisonLegend, comparisonLine, periodSearch } from '@/periodScope';
import { salesChannelLabel } from '@/segments';
import { countAxis, intervalSteps, periodPoints, pointsLabel } from '@/trend';
import type {
    AnalyticsBase,
    ComparedVoucher,
    SharedProps,
    VoucherIssueSource,
    VoucherMeasure,
    VoucherMeasureReading,
    VoucherOverviewFigure,
    VoucherParts,
    VoucherRow,
} from '@/types/cdp';
import { issueSourceLabel, voucherPageHref, voucherStageLabel } from '@/vouchers';

/**
 * A Voucher Performance figure's page (CDP hi-fi v1.0 `vouchers-used.html`, `discount-given.html`,
 * `voucher-order-sales.html`, `voucher-roi.html`; `voucher-trends.js`; HITL 3 group A, A1b), opened from its card:
 * the figure's trend over every Voucher against the period before, beside another figure or up to four Vouchers
 * (Compare vouchers), then its breakdown by Voucher and by the parts the prototype gives it. Voucher ROI is a rate:
 * its breakdown gives each part's own ROI over its discount. The figures are Voucher Performance's, by the same rules.
 */
const props = defineProps<
    AnalyticsBase & {
        measure: VoucherMeasure;
        hasVouchers: boolean;
        performance?: VoucherMeasureReading | null;
        voucherNames: Record<string, string>;
        outletNames: Record<string, string>;
        /** Compare vouchers' list, the most used first. */
        compareWith: VoucherRow[];
        /** The picked Vouchers' figures day by day, in the order picked. */
        compared: ComparedVoucher[];
    }
>();

const page = usePage<SharedProps>();
const manages = computed(() => page.props.nav.vouchers);

const money = (sen: number): string => formatMoney(sen, 'MYR');
const moneyAxis = (sen: number): string => formatMoneyCompact(sen, 'MYR');
/** Voucher ROI: sales less discount for each ringgit of discount, as the prototype prints it (RM 4.12). */
const roi = (ratio: number): string => formatMoney(Math.round(ratio * 100), 'MYR');
/** A part's Voucher ROI, on the sales of its uses that took a discount (v1.1 `salesD`), as the total's. */
const roiOf = (parts: Pick<VoucherParts, 'discount' | 'discountedSales'>): number | null =>
    parts.discount === 0 ? null : (parts.discountedSales - parts.discount) / parts.discount;

type Unit = 'count' | 'rate' | 'money' | 'roi';

/** Each unit's tooltip value and axis labels: lines of one unit share a scale (`TrendChart`'s `scale`). */
const UNITS: Record<Unit, { format: (value: number) => string; axis: (value: number) => string }> = {
    count: { format: formatNumber, axis: countAxis },
    rate: { format: formatShare, axis: formatPercent },
    money: { format: money, axis: moneyAxis },
    roi: { format: roi, axis: (ratio) => formatMoneyCompact(Math.round(ratio * 100), 'MYR') },
};

/** The figures a trend can be set beside, each on its unit's scale. */
const FIGURES: Record<VoucherOverviewFigure, { label: string; unit: Unit }> = {
    issued: { label: __('Vouchers Issued'), unit: 'count' },
    useRate: { label: __('Use Rate'), unit: 'rate' },
    used: { label: __('Vouchers Used'), unit: 'count' },
    discount: { label: __('Discount Given'), unit: 'money' },
    sales: { label: __('Voucher Order Sales'), unit: 'money' },
    roi: { label: __('Voucher ROI'), unit: 'roi' },
};

type Part = keyof VoucherMeasureReading['breakdown'];

const PARTS: Record<Part, { tab: string; column: string }> = {
    voucher: { tab: __('Vouchers'), column: __('Voucher') },
    channel: { tab: __('Order Channels'), column: __('Order Channel') },
    outlet: { tab: __('Outlets'), column: __('Outlet') },
    source: { tab: __('Distribution Methods'), column: __('Distribution Method') },
};

type Definition = {
    better: Better;
    /** Its breakdown's tabs, `voucher-trends.js`'s. */
    parts: Part[];
    /** The figures its trend can be set beside, each on its unit's scale (v1.1 `voucher-trends.js` and `voucher-roi.html` `compares`). */
    compares: VoucherOverviewFigure[];
};

const MEASURES: Record<VoucherMeasure, Definition> = {
    used: { better: 'higher', parts: ['voucher', 'channel', 'outlet'], compares: ['issued', 'useRate'] },
    discount: { better: 'lower', parts: ['voucher', 'outlet'], compares: ['sales', 'used'] },
    sales: { better: 'higher', parts: ['voucher', 'channel'], compares: ['discount', 'used'] },
    roi: { better: 'higher', parts: ['voucher', 'source'], compares: ['discount', 'useRate'] },
};

const definition = computed(() => {
    const { label, unit } = FIGURES[props.measure];

    return { ...MEASURES[props.measure], label, unit, format: UNITS[unit].format, axisLabel: UNITS[unit].axis };
});
const reading = computed(() => props.performance ?? null);

/** Back to Voucher Performance over the same dates. */
const backHref = computed(() => `/vouchers/performance${periodSearch(props.period?.query ?? {})}`);

// ---- The trend: the figure and its change, then the line against the period before.

const figure = computed(() => {
    const now = reading.value?.now[props.measure] ?? null;

    return now === null ? '—' : definition.value.format(now);
});

const change = computed(() => changeOf(reading.value?.now[props.measure] ?? null, reading.value?.before?.[props.measure] ?? null, { better: definition.value.better }));

const against = computed(() => (props.period ? comparisonLine(props.period) : undefined));

const empty = computed(() => {
    if ((reading.value?.now.used ?? 0) === 0) {
        return __('No vouchers were used in the chosen dates.');
    }

    return props.measure === 'roi' && reading.value?.now.discount === 0 ? __('The vouchers used in the chosen dates took no discount, so they have no Voucher ROI.') : null;
});

// ---- Compare with: the figures it can be set beside and Compare vouchers share the colour slots (`shell.js`).

/** The picked Vouchers, in the URL's `with`; a pick shows at once and its line comes with the reload. */
const { ticked, tick, picks, pick, figureColor, recordColor } = useCompareWith<VoucherOverviewFigure, number>(props.compared.map((voucher) => voucher.id));

const options = computed(() => definition.value.compares.map((key) => ({ key, label: FIGURES[key].label, color: figureColor(key) })));

const compareItems = computed(() => props.compareWith.map((voucher) => ({ id: voucher.id, name: voucher.name, sub: voucherStageLabel(voucher.stage.key) })));

function compare(ids: number[]): void {
    pick(ids);

    router.get(picksUrl(ids), {}, { only: ['compared'], preserveState: true, preserveScroll: true, replace: true });
}

const lines = computed<TrendLine[]>(() => {
    const current = reading.value;

    if (current === null) {
        return [];
    }

    const { format, unit } = definition.value;
    // Each figure on its unit's scale: a count beside money gets the right axis, a third unit a scale of its own.
    const figures = definition.value.compares
        .filter((key) => ticked.value.includes(key))
        .map((key) => ({
            key: `figure:${key}`,
            label: FIGURES[key].label,
            color: figureColor(key),
            values: current.series[key],
            format: UNITS[FIGURES[key].unit].format,
            scale: FIGURES[key].unit,
            axis: UNITS[FIGURES[key].unit].axis,
        }));
    const vouchers = picks.value.flatMap((id) => {
        const voucher = props.compared.find((compared) => compared.id === id);

        return voucher === undefined
            ? []
            : [{ key: `voucher:${id}`, label: voucher.name, color: recordColor(id), values: voucher.series[props.measure], format }];
    });

    return [
        {
            key: props.measure,
            label: definition.value.label,
            color: 'var(--series-1)',
            values: current.series[props.measure],
            previous: current.previous?.[props.measure] ?? undefined,
            format,
            scale: unit,
        },
        ...figures,
        ...vouchers,
    ];
});

// ---- The breakdown: a tab a part, each part's figure in both periods.

const part = ref<Part>(MEASURES[props.measure].parts[0]);
const tabs = computed(() => definition.value.parts.map((value) => ({ value, label: PARTS[value].tab })));

function nameOf(key: string): string {
    switch (part.value) {
        case 'voucher':
            return props.voucherNames[key] ?? key;
        case 'channel':
            return salesChannelLabel(key);
        case 'outlet':
            return props.outletNames[key] ?? key;
        case 'source':
            return key === '' ? __('Not known') : issueSourceLabel(key as VoucherIssueSource);
    }
}

const rows = computed<BreakdownRow[]>(() =>
    (reading.value?.breakdown[part.value] ?? []).flatMap((row): BreakdownRow[] => {
        const href = part.value === 'voucher' ? voucherPageHref(row.key, props.period?.query) : null;

        // A rate: each part's own Voucher ROI, over its discount; a part with no discount has none.
        if (props.measure === 'roi') {
            return row.now.used === 0 || row.now.discount === 0
                ? []
                : [{ key: row.key, name: nameOf(row.key), href, value: roiOf(row.now), previous: row.before === null ? null : roiOf(row.before), weight: row.now.discount }];
        }

        const value = row.now[props.measure];

        return value === 0 ? [] : [{ key: row.key, name: nameOf(row.key), href, value, previous: row.before?.[props.measure] ?? null }];
    }),
);
</script>

<template>
    <CdpLayout :title="definition.label" :back-href="backHref">
        <EmptyCard
            v-if="!hasVouchers"
            :title="__('No vouchers yet')"
            :line="__('Make an offer members can use at the counter or online.')"
            :action="manages ? { label: __('New Voucher'), href: '/vouchers/create' } : null"
            data-test="no-vouchers"
        />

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
                <template #compare>
                    <CompareToggles :model-value="ticked" :options="options" @update:model-value="tick">
                        <ComparePicker
                            :model-value="picks"
                            :label="__('Compare vouchers')"
                            :search-label="__('Search vouchers')"
                            :items="compareItems"
                            @update:model-value="compare"
                        />
                    </CompareToggles>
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
                :better="definition.better"
                :weight="measure === 'roi' ? { label: __('Discount Given'), format: money } : null"
                :compared="reading.before !== null"
                :open="part === 'voucher' || part === 'outlet'"
            />
        </template>
    </CdpLayout>
</template>
