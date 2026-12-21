<script setup lang="ts">
import { StackedHistogram } from '@genie/ui/components/charts';
import type { StackedHistogramSeries } from '@genie/ui/components/charts';
import { useExportSection } from '@genie/ui/lib/page-export';
import { Link, router } from '@inertiajs/vue3';
import { IconChevronRight, IconRepeat } from '@tabler/icons-vue';
import { useElementSize } from '@vueuse/core';
import { computed, ref, useTemplateRef } from 'vue';
import { rhythmLabel, stageCadence, stageColor, VISITED_STAGES } from '@/analytics';
import { changeOf } from '@/change';
import AnalyticsEmpty from '@/components/analytics/AnalyticsEmpty.vue';
import RecencyGuide from '@/components/analytics/guides/RecencyGuide.vue';
import PeriodPicker from '@/components/analytics/PeriodPicker.vue';
import RecencyBandDrawer from '@/components/analytics/RecencyBandDrawer.vue';
import TrendSpark from '@/components/analytics/TrendSpark.vue';
import RateRankCard from '@/components/measure/RateRankCard.vue';
import type { RateRankRow } from '@/components/measure/RateRankCard.vue';
import ChangePill from '@/components/page/ChangePill.vue';
import ChoicePill from '@/components/page/ChoicePill.vue';
import HowToButton from '@/components/page/HowToButton.vue';
import HowToRead from '@/components/page/HowToRead.vue';
import Panel from '@/components/page/Panel.vue';
import SegmentedSwitch from '@/components/page/SegmentedSwitch.vue';
import SortTh from '@/components/page/SortTh.vue';
import { useTableSort } from '@/components/page/tableSort';
import TipLabel from '@/components/page/TipLabel.vue';
import { changeCellOf, figureCell, textCell } from '@/exportCells';
import { __, formatNumber, formatShare } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import { comparisonColumnName, periodSearch, withPeriod } from '@/periodScope';
import { salesChannelLabel, stageLabel } from '@/segments';
import type { AnalyticsBase, BucketLink, LifecycleStageRow, MemberSlips, RecencyBandStage, RecencyDistribution, Rhythm } from '@/types/cdp';

/**
 * The Recency Distribution (slice 12; CDP hi-fi `recency-detail.html`): Members by Recency Band over the period, each
 * row opening its band's drawer (v1.1 gaps W20) with the band's *Save as Segment*, then Members by days quiet on the last day, stacked by band, for one Rhythm or all, then
 * Where Members Slip: by the outlet they joined at and by order channel, the share who stepped down from Active in the
 * dates (HITL 19), the highest first. In the page's Excel export: the bands as sorted, the histogram a row a bar, and
 * Where Members Slip's tab shown.
 */
const props = defineProps<
    AnalyticsBase & {
        stages?: LifecycleStageRow[];
        distribution?: RecencyDistribution;
        /** Each Rhythm's Members who have visited, on the last day: the chart's Members when it is picked. */
        rhythmCounts?: Record<Rhythm, number>;
        slips?: MemberSlips;
        outletNames?: Record<string, string>;
        filters: { rhythm: Rhythm | null; axis: 'days' | 'gap'; bin: number };
        options: { rhythms: { key: Rhythm; label: string }[]; bins: number[] };
        /** The programme's tier names by code, for a band's drawer. */
        tierNames: Record<string, string>;
        /** The Rhythm on its own, when one is chosen and segments.build allows it. */
        rhythmSegment: BucketLink | null;
    }
>();

const ALL = 'all';

const query = computed(() => periodSearch(props.period?.query ?? {}));

// ---- Where Members Slip: one ranked list a tab, the most slipping first (`recency-detail.html`).

const slipPart = ref<'outlet' | 'channel'>('outlet');

const slipTabs = [
    { value: 'outlet' as const, label: __('Outlets'), column: __('Outlet'), open: true, noun: __('Outlets') },
    { value: 'channel' as const, label: __('Order Channels'), column: __('Order Channel'), noun: __('Order Channels') },
];

const slipRows = computed<RateRankRow[]>(() =>
    (props.slips?.[slipPart.value] ?? [])
        // A part with no Members on the last day is not ranked; the period before only gives it its Previous Period.
        .filter((row) => row.now.members > 0)
        .map((row) => ({
            key: row.key,
            name: slipPart.value === 'outlet' ? (props.outletNames?.[row.key] ?? row.key) : salesChannelLabel(row.key),
            base: row.now.members,
            part: row.now.slipping,
            previous: row.before && row.before.members > 0 ? row.before.slipping / row.before.members : null,
        })),
);

function filter(change: Partial<{ rhythm: string; axis: string; bin: string | number }>): void {
    const query = { ...Object.fromEntries(new URLSearchParams(window.location.search)), ...change };

    router.get('/lifecycle/recency', { ...query, rhythm: query.rhythm === ALL ? undefined : query.rhythm }, { preserveScroll: true, preserveState: true });
}

const bands = computed(() => {
    const rows = VISITED_STAGES.flatMap((key) => (props.stages ?? []).filter((row) => row.key === key));
    const total = rows.reduce((sum, row) => sum + row.members, 0);
    const top = Math.max(0, ...rows.map((row) => row.members));

    return rows.map((row) => {
        const change = changeOf(row.members, row.previous, { better: row.key === 'active' ? 'higher' : 'lower' });

        return { ...row, key: row.key as RecencyBandStage, share: total === 0 ? 0 : row.members / total, bar: top === 0 ? 0 : row.members / top, change, status: change?.status ?? 'flat' };
    });
});

const compared = computed(() => bands.value.some((band) => band.previous !== null));

/** Members, Share and Change sort from their headers (v1.1 T12); Change by the move against the period before. */
const bandSort = useTableSort(() => bands.value, {
    members: (band) => band.members,
    share: (band) => band.share,
    change: (band) => (band.previous === null || band.previous === 0 ? null : (band.members - band.previous) / band.previous),
});

const labels = computed(() =>
    (props.distribution?.bins ?? []).map((bin) => {
        if (props.filters.axis === 'gap') {
            return bin.to === null ? __(':from× or more', { from: formatNumber(bin.from) }) : `${formatNumber(bin.from)}–${formatNumber(bin.to)}×`;
        }

        if (bin.to === null) {
            return __(':from+ days', { from: formatNumber(bin.from) });
        }

        return bin.from === bin.to ? days(bin.from) : __(':from–:to days', { from: formatNumber(bin.from), to: formatNumber(bin.to) });
    }),
);

/**
 * The axis's own labels (`recency-detail.html`): on days, the first day of every tenth bar or so, thinner when the chart
 * is narrow; on the usual gap, each whole multiple, the last open ("6×+").
 */
const axisLabels = computed(() => {
    const bins = props.distribution?.bins ?? [];

    if (props.filters.axis === 'gap') {
        return bins.map((bin) => (Number.isInteger(bin.from) ? `${formatNumber(bin.from)}×${bin.to === null ? '+' : ''}` : ''));
    }

    const step = Math.max(1, Math.round(bins.length / 10), Math.ceil(bins.length / maxXTicks.value));

    return bins.map((bin, index) => (index % step === 0 ? formatNumber(bin.from) : ''));
});

/** How to read the histogram, in its legend row: the rule on the usual gap (none on days, as the prototype's), then those who never visited. */
const note = computed(() => {
    const never = props.distribution?.neverVisited ?? 0;

    return [
        props.filters.axis === 'gap' ? __('Days quiet divided by each Member\'s own usual gap: the bands change at 2×, 3× and 4× for everyone.') : '',
        never === 0
            ? ''
            : never === 1
              ? __('1 Member has joined but never visited, so they have no days quiet.')
              : __(':count Members have joined but never visited, so they have no days quiet.', { count: formatNumber(never) }),
    ]
        .filter((sentence) => sentence !== '')
        .join(' ');
});

function days(count: number): string {
    return count === 1 ? __('1 day') : __(':days days', { days: formatNumber(count) });
}

const series = computed<StackedHistogramSeries[]>(() =>
    VISITED_STAGES.map((stage) => ({
        key: stage,
        label: stageLabel(stage),
        color: stageColor(stage),
        values: props.distribution?.stages[stage as keyof RecencyDistribution['stages']] ?? [],
    })),
);

// One axis label per 96px of the chart, so the labels never run into each other.
const chart = useTemplateRef<HTMLElement>('chart');
const { width: chartWidth } = useElementSize(chart);
const maxXTicks = computed(() => Math.max(3, Math.floor(chartWidth.value / 96)));

const empty = computed(() => series.value.every((entry) => entry.values.every((value) => value === 0)));

const bandTable = useTemplateRef<HTMLElement>('bandTable');

const chosen = ref<RecencyBandStage | null>(null);
const drawerOpen = ref(false);

function openBand(stage: RecencyBandStage): void {
    chosen.value = stage;
    drawerOpen.value = true;
}

/** A click anywhere on a band's row opens its drawer (v1.1 `tr.clickable`), but not one on its name or selecting text. */
function openRow(stage: RecencyBandStage, event: MouseEvent): void {
    if ((event.target as HTMLElement).closest('a, button') || window.getSelection()?.toString()) {
        return;
    }

    openBand(stage);
}

useExportSection(
    () => ({
        columns: [__('Band'), __('Cadence'), __('Members'), __('Share'), ...(compared.value ? [__('Change')] : [])],
        rows: bandSort.rows.value.map((band) => [
            textCell(stageLabel(band.key)),
            textCell(stageCadence(band.key)),
            figureCell(formatNumber(band.members)),
            figureCell(formatShare(band.share)),
            ...(compared.value ? [changeCellOf(band.change)] : []),
        ]),
    }),
    () => bandTable.value,
);

useExportSection(
    () =>
        empty.value
            ? null
            : {
                  columns: [props.filters.axis === 'days' ? __('Days Since Last Order') : __('Usual Gaps Since Last Order'), ...series.value.map((entry) => entry.label), __('Members')],
                  rows: labels.value.map((label, index) => [
                      textCell(label),
                      ...series.value.map((entry) => figureCell(formatNumber(entry.values[index] ?? 0))),
                      figureCell(formatNumber(series.value.reduce((sum, entry) => sum + (entry.values[index] ?? 0), 0))),
                  ]),
              },
    () => chart.value,
);

const rhythm = computed({
    get: () => props.filters.rhythm ?? ALL,
    set: (value: string) => filter({ rhythm: value }),
});
/** v1.1: each Rhythm with its Members, "Weekly, 1,234". */
function rhythmOption(key: Rhythm): string {
    const count = props.rhythmCounts?.[key];

    return count === undefined ? rhythmLabel(key) : __(':rhythm, :count', { rhythm: rhythmLabel(key), count: formatNumber(count) });
}
const rhythmOptions = computed(() => [{ value: ALL, label: __('All Rhythms') }, ...props.options.rhythms.map((option) => ({ value: option.key as string, label: rhythmOption(option.key) }))]);
/** Under the chart's title when a Rhythm narrows it (v1.1 `histSub`): "Weekly only, 1,234 members". */
const rhythmCaption = computed(() => {
    const picked = props.filters.rhythm;
    const count = picked === null ? undefined : props.rhythmCounts?.[picked];

    return picked === null || count === undefined ? undefined : __(':rhythm only, :count members', { rhythm: rhythmLabel(picked), count: formatNumber(count) });
});

const axis = computed({
    get: () => props.filters.axis,
    set: (value: 'days' | 'gap') => filter({ axis: value }),
});
const bin = computed({
    get: () => String(props.filters.bin),
    set: (value: string) => filter({ bin: value }),
});
</script>

<template>
    <CdpLayout :title="__('Recency Distribution')" :back-href="`/lifecycle${query}`">
        <AnalyticsEmpty v-if="unavailable || !period || !asOf || !firstOrderOn || !distribution || !stages || !slips" :unavailable="unavailable" />

        <template v-else>
            <PeriodPicker :period="period" :first-order-on="firstOrderOn" :as-of="asOf" compare />

            <Panel :title="__('Members by Recency Band')" :description="__('On the last day of the dates')">
                <template #title-end><HowToButton guide="recency" /></template>
                <div class="data-tbl-wrap @container">
                    <table ref="bandTable" class="data-tbl data-tbl--card data-tbl--bands" data-test="bands">
                        <thead>
                            <tr>
                                <th>{{ __('Band') }}</th>
                                <th class="cadence-col">
                                    <TipLabel
                                        :tip="
                                            __(
                                                'Days since the last Visit, against the Member\'s usual gap: the median days between their own Visits, held between 7 and 45 days, and 14 days until they have visited on two days.',
                                            )
                                        "
                                    >
                                        {{ __('Cadence') }}
                                    </TipLabel>
                                </th>
                                <SortTh :sort="bandSort" column="members" class="r">{{ __('Members') }}</SortTh>
                                <SortTh :sort="bandSort" column="share" class="r">{{ __('Share') }}</SortTh>
                                <SortTh v-if="compared" :sort="bandSort" column="change" class="r">{{ __('Change') }}</SortTh>
                                <th>{{ __('Trend') }}</th>
                                <th class="rank-tbl-go"><span class="sr-only">{{ __('Open') }}</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="band in bandSort.rows.value" :key="band.key" class="data-tbl-opens" :data-test="`band-${band.key}`" @click="openRow(band.key, $event)">
                                <td>
                                    <span class="data-tbl-bln">
                                        <span class="data-tbl-bar" :style="{ width: `${band.bar * 100}%` }" aria-hidden="true" />
                                        <span class="data-tbl-nm inline-flex items-center gap-2">
                                            <i class="size-2 shrink-0 rounded-full" :style="{ background: stageColor(band.key) }" aria-hidden="true" />
                                            <button
                                                type="button"
                                                class="data-tbl-act"
                                                aria-haspopup="dialog"
                                                :aria-label="__('Open :band Members', { band: stageLabel(band.key) })"
                                                :data-test="`open-band-${band.key}`"
                                                @click="openBand(band.key)"
                                            >
                                                {{ stageLabel(band.key) }}
                                            </button>
                                        </span>
                                    </span>
                                </td>
                                <td class="cadence-col text-(--ink3)">{{ stageCadence(band.key) }}</td>
                                <td class="r" data-test="members"><b>{{ formatNumber(band.members) }}</b></td>
                                <td class="r text-(--ink3)">{{ formatShare(band.share) }}</td>
                                <td v-if="compared" class="r">
                                    <ChangePill v-if="band.change" :change="band.change" data-test="change" />
                                </td>
                                <td><TrendSpark :values="band.trend" :status="band.status" /></td>
                                <td class="rank-tbl-go"><IconChevronRight aria-hidden="true" /></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </Panel>

            <Panel :title="filters.axis === 'days' ? __('Members by Days Since Last Order') : __('Members by Usual Gaps Since Last Order')" :description="rhythmCaption">
                <template #actions>
                    <ChoicePill
                        v-model="rhythm"
                        :icon="IconRepeat"
                        :label="filters.rhythm === null ? __('All Rhythms') : rhythmOption(filters.rhythm)"
                        :options="rhythmOptions"
                        :name="__('Rhythm')"
                        :applied="filters.rhythm !== null"
                        chevron
                        test-id="rhythm"
                        @clear="filter({ rhythm: ALL })"
                    />
                    <SegmentedSwitch
                        v-model="axis"
                        :options="[
                            { value: 'days', label: __('Days') },
                            { value: 'gap', label: __('Times usual gap') },
                        ]"
                        :aria-label="__('Measure')"
                        data-test="axis"
                    />
                    <SegmentedSwitch v-if="filters.axis === 'days'" v-model="bin" :options="options.bins.map((value) => ({ value: String(value), label: days(value) }))" :aria-label="__('Bar width')" data-test="bins" />
                    <Link v-if="rhythmSegment" :href="withPeriod(rhythmSegment.href, period.query)" class="page-btn page-btn--sec" data-test="rhythm-segment">
                        {{ rhythmSegment.existing ? __('Open Segment') : __('Save as Segment') }}
                    </Link>
                </template>

                <p v-if="empty" class="data-tbl-empty" data-test="recency-empty">{{ __('No Member with this Rhythm has visited yet.') }}</p>
                <div v-else ref="chart" class="recency-hist">
                    <!-- The prototype's: bars and their labels alone, the legend under them, how to read it at its right. -->
                    <StackedHistogram
                        :axis-labels="axisLabels"
                        :labels="labels"
                        :series="series"
                        :total-label="__('Members')"
                        :value-formatter="formatNumber"
                        bare
                        legend-below
                        data-test="histogram"
                    >
                        <template v-if="note" #note>{{ note }}</template>
                    </StackedHistogram>
                </div>
            </Panel>

            <RateRankCard
                v-model:tab="slipPart"
                :previous-column="comparisonColumnName(period)"
                :title="__('Where Members Slip')"
                :tooltip="__('Members who stepped down from Active to Lapsing, At risk or Dormant in the dates, as a share of the Members on their last day. A Member belongs to the outlet they joined at, and to the channel of their first order, or the one they joined through before any order.')"
                :tabs="slipTabs"
                :heads="[__('Members'), __('Slipping')]"
                :rows="slipRows"
                :compared="period.previous !== null"
                better="lower"
                data-test="slips"
            />

            <RecencyBandDrawer v-model:open="drawerOpen" :stage="chosen" :period="period" :tier-names="tierNames" />

            <HowToRead id="recency" :title="__('How to Read the Recency Distribution')">
                <RecencyGuide :stages="stages" :day="period.end" on-page />
            </HowToRead>
        </template>
    </CdpLayout>
</template>
