<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { goalOf } from '@/campaignBuilder';
import type { GoalKey } from '@/campaignBuilder';
import { triggerLabel } from '@/campaigns';
import { changeOf } from '@/change';
import type { Better } from '@/change';
import AnalyticsEmpty from '@/components/analytics/AnalyticsEmpty.vue';
import PeriodPicker from '@/components/analytics/PeriodPicker.vue';
import type { TrendLine } from '@/components/charts/TrendChart.vue';
import CompareToggles from '@/components/measure/CompareToggles.vue';
import { picksUrl, useCompareWith } from '@/components/measure/compareWith';
import MeasureBreakdownCard from '@/components/measure/MeasureBreakdownCard.vue';
import type { BreakdownRow, BreakdownTab } from '@/components/measure/MeasureBreakdownCard.vue';
import MeasureTrendCard from '@/components/measure/MeasureTrendCard.vue';
import ComparePicker from '@/components/page/ComparePicker.vue';
import EmptyCard from '@/components/page/EmptyCard.vue';
import { __, formatDate, formatDateSpan, formatMoney, formatMoneyCompact, formatMoneyWhole, formatNumber, formatPercent, formatShare } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import { sendChannelLabel } from '@/messaging';
import { comparisonColumnName, comparisonLegend, comparisonLine, periodSearch } from '@/periodScope';
import { countAxis, intervalSteps, periodPoints, pointsLabel } from '@/trend';
import type {
    AnalyticsBase,
    AutomationTrigger,
    CampaignFigure,
    CampaignMeasure,
    CampaignMeasureReading,
    CampaignPart,
    CampaignPartRow,
    CampaignPick,
    CampaignTotals,
    ComparedCampaign,
} from '@/types/cdp';

/**
 * A Campaign Performance figure's page (CDP prototype v1.1 `members-messaged.html`, `response-rate.html`,
 * `attributable-sales.html`, `total-cost.html`, `overall-roi.html`; `campaign-trends.js` on `shell.js` `trendPage`;
 * K9), opened from its card: the figure point by point against the period before, beside the lines Compare with sets
 * by it (the prototype's, then the other figures, every one at once if wanted, each on its unit's scale) and up to
 * four Campaigns and Automations (Compare campaigns, in
 * the URL's `with`, which reloads `compared` only), then its breakdown. A count or an amount adds up across the
 * breakdown's rows; a rate gives each row its own over what it is over. The figures are Campaign Performance's.
 */
const props = defineProps<
    AnalyticsBase & {
        measure: CampaignMeasure;
        /** Its breakdown's tabs, in the prototype's order. */
        parts: CampaignPart[];
        hasCampaigns: boolean;
        mobileApp: boolean;
        canManage: boolean;
        reading?: CampaignMeasureReading;
        /** Compare campaigns' list: the Campaigns that have sent, the latest first, then the Automations that have run. */
        compareWith?: CampaignPick[];
        /** The picked Campaigns' and Automations' figures point by point, in the order picked. */
        compared?: ComparedCampaign[];
    }
>();

const dash = '—';
const money = (sen: number): string => formatMoney(sen, 'MYR');
/** An ROI as the prototype prints it: what each RM 1 of cost brought back after the cost, "RM 4.78". */
const roi = (ratio: number): string => formatMoney(Math.round(ratio * 100), 'MYR');

type Unit = 'count' | 'rate' | 'money' | 'roi';

const UNITS: Record<Unit, { format: (value: number) => string; axis: (value: number) => string }> = {
    count: { format: formatNumber, axis: countAxis },
    rate: { format: formatShare, axis: formatPercent },
    money: { format: (sen) => formatMoneyWhole(sen, 'MYR'), axis: (sen) => formatMoneyCompact(sen, 'MYR') },
    roi: { format: roi, axis: (ratio) => formatMoneyCompact(Math.round(ratio * 100), 'MYR') },
};

/** Response Rate's Average of All: the last 364 days' rate, drawn flat. */
type Line = CampaignFigure | 'average';

const LINES: Record<Line, { label: string; unit: Unit }> = {
    messaged: { label: __('Members Messaged'), unit: 'count' },
    ordered: { label: __('Ordered After'), unit: 'count' },
    optOuts: { label: __('Opt-outs'), unit: 'count' },
    rate: { label: __('Response Rate'), unit: 'rate' },
    average: { label: __('Average of All'), unit: 'rate' },
    sales: { label: __('Attributable Sales'), unit: 'money' },
    cost: { label: __('Total Cost'), unit: 'money' },
    roi: { label: __('Overall ROI'), unit: 'roi' },
    messagingRoi: { label: __('Messaging ROI'), unit: 'roi' },
    voucherRoi: { label: __('Voucher ROI'), unit: 'roi' },
};

type Definition = {
    figure: CampaignFigure;
    better: Better;
    /** The lines Compare with sets beside it: the prototype's (`campaign-trends.js` `EXTRA`), then the other figures. */
    compares: Line[];
    /** A rate's breakdown (`k2`): what each row's rate is over. */
    weight?: { figure: keyof CampaignTotals; label: string; format: (value: number) => string };
};

const MEASURES: Record<CampaignMeasure, Definition> = {
    'members-messaged': { figure: 'messaged', better: 'higher', compares: ['ordered', 'optOuts', 'rate', 'sales', 'cost', 'roi'] },
    'response-rate': {
        figure: 'rate',
        better: 'higher',
        compares: ['average', 'messaged', 'sales', 'cost', 'roi'],
        weight: { figure: 'asked', label: __('Sent'), format: formatNumber },
    },
    'attributable-sales': { figure: 'sales', better: 'higher', compares: ['cost', 'ordered', 'messaged', 'rate', 'roi'] },
    'total-cost': { figure: 'cost', better: 'lower', compares: ['sales', 'messaged', 'rate', 'roi'] },
    'overall-roi': {
        figure: 'roi',
        better: 'higher',
        compares: ['cost', 'rate', 'messagingRoi', 'voucherRoi', 'messaged', 'sales'],
        weight: { figure: 'cost', label: __('Total Cost'), format: money },
    },
};

/** Each tab's name and its rows' column; Cost Types and Campaign Type keep their order, the open sets show six. */
const PARTS: Record<CampaignPart, { tab: string; column: string; fixed?: boolean; open?: boolean }> = {
    channel: { tab: __('Broadcast Channels'), column: __('Broadcast Channel') },
    outreach: { tab: __('Campaigns'), column: __('Campaign'), open: true },
    type: { tab: __('Campaign Type'), column: __('Campaign Type'), fixed: true },
    goal: { tab: __('Goals'), column: __('Goal'), open: true },
    segment: { tab: __('Segments'), column: __('Segment'), open: true },
    cost: { tab: __('Cost Types'), column: __('Cost Type'), fixed: true },
};

const definition = computed(() => MEASURES[props.measure]);
const figure = computed(() => definition.value.figure);
const unit = computed(() => LINES[figure.value].unit);
const label = computed(() => LINES[figure.value].label);
const backHref = computed(() => `/campaigns/performance${periodSearch(props.period?.query ?? {})}`);
const sent = computed(() => (props.reading ? props.reading.now.sends > 0 || props.reading.now.messaged > 0 : false));

// ---- The trend: the figure and its change, then the line against the period before.

const value = computed(() => (sent.value ? (props.reading?.now[figure.value] ?? null) : null));
/** No comparison figure, no comparison: the period before sent nothing, or its figure was nothing or zero. */
const was = computed(() => {
    const before = props.reading?.before?.[figure.value] ?? null;

    return before === 0 ? null : before;
});
const shown = computed(() => (value.value === null ? dash : UNITS[unit.value].format(value.value)));
const change = computed(() => changeOf(value.value, was.value, { better: definition.value.better, rate: unit.value === 'rate' }));
const against = computed(() => (props.period ? comparisonLine(props.period) : undefined));
const empty = computed(() => (sent.value ? null : __('No campaigns sent in these dates.')));

// ---- Compare with: the lines it can be set beside and Compare campaigns share the colour slots (`shell.js`).

/** Voucher ROI and Messaging ROI need Vouchers: without the Mobile App, neither (the prototype's NOAPP). */
const compares = computed(() => definition.value.compares.filter((line) => props.mobileApp || (line !== 'voucherRoi' && line !== 'messagingRoi')));

const { ticked, tick, picks, pick, figureColor, recordColor } = useCompareWith<Line>((props.compared ?? []).map((campaign) => campaign.key));

const options = computed(() => compares.value.map((key) => ({ key, label: LINES[key].label, color: figureColor(key) })));

const compareItems = computed(() =>
    (props.compareWith ?? []).map((pick) => ({
        id: pick.key,
        name: pick.name,
        sub: pick.automation
            ? __('Automation')
            : pick.from === null
              ? ''
              : pick.until === null
                ? __('From :date', { date: formatDate(pick.from) })
                : formatDateSpan(pick.from, pick.until),
    })),
);

function compare(keys: string[]): void {
    pick(keys);

    router.get(picksUrl(keys), {}, { only: ['compared'], preserveState: true, preserveScroll: true, replace: true });
}

const lines = computed<TrendLine[]>(() => {
    const reading = props.reading;

    if (!reading || !sent.value) {
        return [];
    }

    const own = figure.value;
    const format = UNITS[unit.value].format;
    // Each figure on its unit's scale, in Compare with's order (`campaign-trends.js` `EXTRA`), as the prototype's key.
    const figures = compares.value
        .filter((key) => ticked.value.includes(key))
        .map((key) => ({
            key: `figure:${key}`,
            label: LINES[key].label,
            color: figureColor(key),
            values: key === 'average' ? reading.series[own].map(() => reading.average) : reading.series[key],
            format: UNITS[LINES[key].unit].format,
            scale: LINES[key].unit,
            axis: UNITS[LINES[key].unit].axis,
        }));
    const campaigns = picks.value.flatMap((key) => {
        const campaign = (props.compared ?? []).find((compared) => compared.key === key);

        return campaign === undefined ? [] : [{ key: `campaign:${key}`, label: campaign.name, color: recordColor(key), values: campaign.series[own], format }];
    });

    return [
        { key: own, label: label.value, color: 'var(--series-1)', values: reading.series[own], previous: reading.previous?.[own] ?? undefined, format, scale: unit.value },
        ...figures,
        ...campaigns,
    ];
});

// ---- The breakdown: a tab a part, each part's figure in both periods.

const part = ref<CampaignPart>(props.parts[0]);
const tabs = computed<BreakdownTab<CampaignPart>[]>(() => props.parts.map((value) => ({ value, label: PARTS[value].tab, fixed: PARTS[value].fixed })));

const TYPES: Record<string, string> = { once: __('One-off'), repeating: __('Scheduled'), automation: __('Automation') };

const CHANNELS: Record<string, string> = { offer: __('Offer Only'), automations: __('Automations') };

const COSTS: Record<string, string> = { messaging: __('Messaging'), discount: __('Discount Given'), points: __('Bonus Points Given') };

function nameOf(row: CampaignPartRow): string {
    switch (part.value) {
        case 'outreach':
            return row.name ?? row.key;
        case 'type':
            return TYPES[row.key] ?? row.key;
        case 'goal':
            return row.key === 'other_automations' ? __('Other Automations') : goalOf(row.key as GoalKey).name;
        case 'segment':
            return row.key === 'none' ? __('No Segment') : row.key.startsWith('t:') ? triggerLabel(row.key.slice(2) as AutomationTrigger) : (row.name ?? row.key);
        case 'channel':
            return CHANNELS[row.key] ?? sendChannelLabel(row.key as 'whatsapp' | 'sms' | 'push');
        case 'cost':
            return COSTS[row.key] ?? row.key;
    }
}

/** A row's figure: a rate of nobody asked is nothing; an ROI with no sales, as the prototype leaves it, nothing. */
function figureOf(totals: CampaignTotals): number | null {
    if (figure.value === 'roi') {
        return totals.sales > 0 ? totals.roi : null;
    }

    return totals[figure.value];
}

const rows = computed<BreakdownRow[]>(() =>
    (props.reading?.breakdown[part.value] ?? []).flatMap((row): BreakdownRow[] => {
        const weight = definition.value.weight;
        const fixed = PARTS[part.value].fixed === true;

        // A rate leaves out a part that asked nobody for an order (an Announcement), as the prototype does.
        if (figure.value === 'rate' && row.now.asked === 0) {
            return [];
        }

        // An open set lists the parts with anything in either period; a fixed one lists them all.
        if (!fixed && weight === undefined && !row.now[figure.value] && !row.before?.[figure.value]) {
            return [];
        }

        return [
            {
                key: row.key,
                name: nameOf(row),
                href: row.href ?? null,
                value: figureOf(row.now),
                previous: row.before === null ? null : figureOf(row.before),
                weight: weight === undefined ? undefined : (row.now[weight.figure] as number),
            },
        ];
    }),
);
</script>

<template>
    <CdpLayout :title="label" :back-href="backHref">
        <EmptyCard
            v-if="!hasCampaigns"
            :title="__('No campaigns yet')"
            :line="__('Send members a message with an offer, or promote one yourself.')"
            :action="canManage ? { label: __('Add Campaign'), href: '/campaigns/create' } : null"
            data-test="no-campaigns"
        />

        <AnalyticsEmpty v-else-if="unavailable || !period || !asOf || !firstOrderOn || !reading" :unavailable="unavailable" />

        <template v-else>
            <PeriodPicker :period="period" :first-order-on="firstOrderOn" :as-of="asOf" compare />

            <MeasureTrendCard
                :previous-label="comparisonLegend(period)"
                :measure="label"
                :figure="shown"
                :change="change"
                :against="against"
                :note="__('in the chosen dates')"
                :points="periodPoints(period)"
                :label-steps="intervalSteps(period.interval)"
                :lines="lines"
                :axis-label="UNITS[unit].axis"
                :label="pointsLabel(label, period.interval)"
                :empty="empty"
            >
                <template #compare>
                    <CompareToggles :model-value="ticked" :options="options" @update:model-value="tick">
                        <ComparePicker
                            :model-value="picks"
                            :label="__('Compare campaigns')"
                            :search-label="__('Search campaigns')"
                            :items="compareItems"
                            @update:model-value="compare"
                        />
                    </CompareToggles>
                </template>
            </MeasureTrendCard>

            <MeasureBreakdownCard
                v-model:tab="part"
                :previous-column="comparisonColumnName(period)"
                :measure="label"
                :tabs="tabs"
                :column="PARTS[part].column"
                :noun="PARTS[part].tab"
                :rows="rows"
                :format="UNITS[unit].format"
                :better="definition.better"
                :rate="unit === 'rate'"
                :weight="definition.weight ? { label: definition.weight.label, format: definition.weight.format } : null"
                :compared="reading.before !== null"
                :open="PARTS[part].open"
            />
        </template>
    </CdpLayout>
</template>
