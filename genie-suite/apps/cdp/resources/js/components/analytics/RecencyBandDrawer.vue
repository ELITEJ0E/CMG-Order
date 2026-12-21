<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { IconX } from '@tabler/icons-vue';
import { DialogClose, DialogContent, DialogDescription, DialogOverlay, DialogPortal, DialogRoot, DialogTitle } from 'reka-ui';
import { computed, ref, watch } from 'vue';
import { stageColor } from '@/analytics';
import TrendChart from '@/components/charts/TrendChart.vue';
import type { TrendLine } from '@/components/charts/TrendChart.vue';
import RankTable from '@/components/page/RankTable.vue';
import type { RankRow } from '@/components/page/RankTable.vue';
import SegmentedSwitch from '@/components/page/SegmentedSwitch.vue';
import { __, formatDayMonth, formatNumber, formatPercent, formatShare } from '@/i18n';
import { orderChannelLabel } from '@/loyalty';
import { periodSearch, withPeriod } from '@/periodScope';
import { stageLabel } from '@/segments';
import { countAxis, intervalSteps, periodPoints, pointsLabel } from '@/trend';
import type { ChartPoint } from '@/trend';
import type { AnalyticsPeriod, RecencyBandData, RecencyBandStage } from '@/types/cdp';

/**
 * Recency's band drawer (CDP v1.1 gaps W20; prototype v1.1 `recency-band.js`), opened from a band row on Member Trends'
 * Recency Distribution and on Recency: on the page's dates, the band's ways out (Message These Members, Save as Segment,
 * View These Members, by permission), its Members, Share of Base, median days quiet and the middle 80% of them on the
 * last day; its line beside All Members, in Members or as a share; where its Members were the day before the dates and
 * where that day's went; and its Members by tier and by usual Order Channel. Read when opened, and again when the band
 * or the dates change while it is open (v1.1 `onPeriod`).
 */
const props = defineProps<{
    /** The band the drawer shows; null until a row is chosen. */
    stage: RecencyBandStage | null;
    /** The page's dates: their query is the drawer's, their points the line's. */
    period: AnalyticsPeriod;
    /** The programme's tier names by code; a code it no longer has shows as itself. */
    tierNames: Record<string, string>;
}>();

const open = defineModel<boolean>('open', { required: true });

type Reading = { key: string; data: RecencyBandData; points: ChartPoint[]; steps: readonly number[]; interval: AnalyticsPeriod['interval'] };

const reading = ref<Reading | null>(null);
const failed = ref(false);
const mode = ref<'count' | 'share'>('count');
/** The latest request: an answer to an earlier one is dropped. */
let asked = 0;

const search = computed(() => periodSearch(props.period.query));

async function load(): Promise<void> {
    const stage = props.stage;

    if (stage === null) {
        return;
    }

    const key = `${stage}${search.value}`;
    const { points, interval } = props.period;
    const ask = ++asked;
    failed.value = false;

    // Another band or other dates: their figures are not shown while these are read.
    if (reading.value?.key !== key) {
        reading.value = null;
    }

    try {
        const response = await fetch(`/lifecycle/recency/bands/${stage}${search.value}`, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        });

        if (!response.ok) {
            throw new Error(`Recency band request failed: ${response.status}`);
        }

        const data = (await response.json()) as RecencyBandData;

        if (ask === asked) {
            reading.value = { key, data, points: periodPoints({ interval, points }), steps: intervalSteps(interval), interval };
        }
    } catch {
        if (ask === asked) {
            failed.value = true;
        }
    }
}

watch(open, (opened) => {
    if (opened) {
        mode.value = 'count';
    }
});

watch(
    () => [open.value, props.stage, search.value] as const,
    ([opened]) => {
        if (opened) {
            void load();
        }
    },
    { immediate: true },
);

const data = computed(() => reading.value?.data ?? null);

/** v1.1's title case for the band in a heading or key: "At Risk". */
const BAND_TITLE: Record<RecencyBandStage, () => string> = {
    active: () => __('Active'),
    lapsing: () => __('Lapsing'),
    at_risk: () => __('At Risk'),
    dormant: () => __('Dormant'),
};

/** The band's range, under its name (v1.1 `window.recencyBand`). */
const BAND_RANGE: Record<RecencyBandStage, () => string> = {
    active: () => __('Up to 2× their usual gap'),
    lapsing: () => __('2× to 3× their usual gap'),
    at_risk: () => __('3× to 4× their usual gap'),
    dormant: () => __('Over 4× their usual gap'),
};

const dash = '–';

const figures = computed(() => {
    const current = data.value;

    if (!current) {
        return [];
    }

    return [
        { key: 'members', label: __('Members'), value: formatNumber(current.members) },
        // Of the four bands, as the row it opened from (v1.1 `TOT`).
        { key: 'share', label: __('Share of Base'), value: current.share === null ? dash : formatShare(current.share) },
        { key: 'median', label: __('Median Days Quiet'), value: current.days ? formatNumber(current.days.median) : dash },
        {
            key: 'spans',
            label: __('Middle 80% Spans'),
            value: current.days ? __(':low–:highd', { low: formatNumber(current.days.low), high: formatNumber(current.days.high) }) : dash,
        },
    ];
});

const title = computed(() => (props.stage ? BAND_TITLE[props.stage]() : ''));

const chartTitle = computed(() => (props.stage ? __(':band Members Over Time', { band: title.value }) : ''));

const lines = computed<TrendLine[]>(() => {
    const trend = data.value?.trend;

    if (!trend) {
        return [];
    }

    if (mode.value === 'share') {
        return [
            {
                key: 'share',
                label: __(':band (share of all members)', { band: title.value }),
                color: 'var(--series-1)',
                values: trend.band.map((members, index) => (trend.all[index] ? members / trend.all[index] : null)),
                format: formatShare,
            },
        ];
    }

    return [
        { key: 'band', label: title.value, color: 'var(--series-1)', values: trend.band, format: formatNumber },
        { key: 'all', label: __('All Members'), color: 'var(--axis)', values: trend.all, format: formatNumber },
    ];
});

/** A pale bar in a band's colour, as the prototype's movement rows (Campaigns Performance's `pale`). */
const pale = (color: string): string => `color-mix(in srgb, ${color} 22%, var(--card-bg))`;

/** A list's rows with Members, the most first as given: the bar against the largest, the share of the rows. */
function ranked<T extends { members: number }>(rows: T[], keyOf: (row: T) => string, nameOf: (row: T) => string, colorOf?: (row: T) => string): RankRow[] {
    const shown = rows.filter((row) => row.members > 0);
    const total = shown.reduce((sum, row) => sum + row.members, 0);
    const largest = Math.max(1, ...shown.map((row) => row.members));

    return shown.map((row) => ({
        key: keyOf(row),
        name: nameOf(row),
        bar: row.members / largest,
        barColor: colorOf ? pale(colorOf(row)) : undefined,
        value: formatNumber(row.members),
        support: formatShare(row.members / total),
        href: null,
    }));
}

const cameFrom = computed(() =>
    ranked(
        data.value?.cameFrom ?? [],
        (row) => row.stage ?? 'none',
        (row) => (row.stage === null ? __('No order yet') : stageLabel(row.stage)),
        (row) => stageColor(row.stage ?? 'never_visited'),
    ),
);

const wentTo = computed(() =>
    ranked(
        data.value?.wentTo ?? [],
        (row) => row.stage,
        (row) => stageLabel(row.stage),
        (row) => stageColor(row.stage),
    ),
);

const tiers = computed(() =>
    ranked(
        data.value?.tiers ?? [],
        (row) => row.key,
        (row) => props.tierNames[row.key] ?? row.key,
    ),
);

// v1.1 counts the four order channels only: Members with no Visit in the year have no usual channel, and no row.
const channels = computed(() =>
    ranked(
        (data.value?.channels ?? []).filter((row): row is { key: string; members: number } => row.key !== null),
        (row) => row.key,
        (row) => orderChannelLabel(row.key),
    ),
);

const dayHead = (day: string): string => __('Band on :day', { day: formatDayMonth(day) });

const link = (href: string): string => withPeriod(href, props.period.query);
</script>

<template>
    <DialogRoot v-model:open="open">
        <DialogPortal>
            <DialogOverlay class="rec-scrim" />
            <DialogContent class="rec-sheet rch rb" data-test="band-drawer">
                <header class="rch-h">
                    <div class="rch-ht">
                        <DialogTitle class="rch-title rb-title">
                            <i v-if="stage" class="rb-dot" :style="{ background: stageColor(stage) }" aria-hidden="true" />
                            {{ stage ? stageLabel(stage) : '' }}
                        </DialogTitle>
                        <DialogDescription class="rch-sub">{{ stage ? BAND_RANGE[stage]() : '' }}</DialogDescription>
                    </div>
                    <DialogClose class="rec-ibtn" :title="__('Close')" :aria-label="__('Close')" data-test="band-close">
                        <IconX aria-hidden="true" />
                    </DialogClose>
                </header>

                <div class="rch-b">
                    <p v-if="failed" class="rch-note" role="alert">
                        {{ __('The figures could not be read.') }}
                        <button type="button" class="lnk-btn" data-test="band-retry" @click="load">{{ __('Try again') }}</button>
                    </p>
                    <p v-else-if="!data" class="rch-note" aria-live="polite">{{ __('Reading the figures…') }}</p>

                    <template v-if="data && reading">
                        <div class="rb-acts" data-test="band-actions">
                            <Link v-if="data.actions.message" :href="link(data.actions.message)" class="page-btn page-btn--sm" data-test="band-message">
                                {{ __('Message These Members') }}
                            </Link>
                            <Link v-if="data.actions.segment" :href="link(data.actions.segment.href)" class="page-btn page-btn--sec page-btn--sm" data-test="band-segment">
                                {{ data.actions.segment.existing ? __('Open Segment') : __('Save as Segment') }}
                            </Link>
                            <Link :href="link(data.actions.members)" class="page-btn page-btn--sec page-btn--sm" data-test="band-view">
                                {{ __('View These Members') }}
                            </Link>
                        </div>

                        <div class="rch-figs" data-test="band-figures">
                            <div v-for="fig in figures" :key="fig.key" class="rch-fig" :data-test="`band-${fig.key}`">
                                <span>{{ fig.label }}</span>
                                <b class="tabular-nums">{{ fig.value }}</b>
                            </div>
                        </div>

                        <section v-if="data.trend.band.length > 0" class="rch-sec" data-test="band-trend">
                            <div class="rb-sec-h">
                                <h3>{{ chartTitle }}</h3>
                                <SegmentedSwitch
                                    v-model="mode"
                                    :options="[
                                        { value: 'count', label: __('Count') },
                                        { value: 'share', label: __('Share') },
                                    ]"
                                    :aria-label="__('Show the band as')"
                                    data-test="band-mode"
                                />
                            </div>
                            <TrendChart
                                :points="reading.points"
                                :label-steps="reading.steps"
                                :lines="lines"
                                :axis-label="mode === 'share' ? formatPercent : countAxis"
                                zero
                                :label="pointsLabel(mode === 'share' ? __(':band as a share of all members', { band: title }) : __(':band Members', { band: title }), reading.interval)"
                            />
                        </section>

                        <section v-if="data.period?.dayBefore && cameFrom.length > 0" class="rch-sec" data-test="band-came-from">
                            <h3>{{ __('Where These Members Came From') }}</h3>
                            <RankTable class="cu-gap" :rows="cameFrom" :heads="[dayHead(data.period.dayBefore), __('Members'), __('Share')]" />
                        </section>

                        <section v-if="data.period && wentTo.length > 0" class="rch-sec" data-test="band-went">
                            <h3>{{ __('Where These Members Went') }}</h3>
                            <RankTable class="cu-gap" :rows="wentTo" :heads="[dayHead(data.period.end), __('Members'), __('Share')]" />
                        </section>

                        <section v-if="tiers.length > 0" class="rch-sec" data-test="band-tiers">
                            <h3>{{ __('Members by Tier') }}</h3>
                            <RankTable class="cu-gap" :rows="tiers" :heads="[__('Tier'), __('Members'), __('Share')]" />
                        </section>

                        <section v-if="channels.length > 0" class="rch-sec" data-test="band-channels">
                            <h3>{{ __('Members by Order Channel') }}</h3>
                            <RankTable class="cu-gap" :rows="channels" :heads="[__('Order Channel'), __('Members'), __('Share')]" />
                        </section>
                    </template>
                </div>
            </DialogContent>
        </DialogPortal>
    </DialogRoot>
</template>
