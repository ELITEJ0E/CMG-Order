<script setup lang="ts">
import { useExportPage, useExportSection } from '@genie/ui/lib/page-export';
import { Link } from '@inertiajs/vue3';
import { IconChevronRight, IconPlus, IconX } from '@tabler/icons-vue';
import { computed, ref, useTemplateRef } from 'vue';
import ValueMap from '@/components/charts/ValueMap.vue';
import type { MapPoint } from '@/components/charts/ValueMap.vue';
import ChoicePill from '@/components/page/ChoicePill.vue';
import PageBar from '@/components/page/PageBar.vue';
import Panel from '@/components/page/Panel.vue';
import RankTable from '@/components/page/RankTable.vue';
import type { RankRow } from '@/components/page/RankTable.vue';
import SegmentedSwitch from '@/components/page/SegmentedSwitch.vue';
import { figureCell, textCell } from '@/exportCells';
import { __, formatDate, formatDateTime, formatDecimal, formatFixed, formatMoney, formatMoneyWhole, formatNumber, formatShare } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import { rememberedLink } from '@/periodScope';
import { cadenceLabel } from '@/segments';
import { useSessionChoice } from '@/session';
import { compareColor, keepSlots } from '@/trend';
import type { SegmentBaseline, SegmentCadence, SegmentCompareRow } from '@/types/cdp';

/**
 * Segment Performance (slice 12, D13, D15; CDP hi-fi v1.0 `segments.html`): no KPI row; the Best Performing Segments
 * beside the Visit Cadences, then Visits a Month against Average Order beside Compare Segments. Every figure is from
 * each Segment's latest run, over the 91 days to it. Readable with cdp.view; rows open a Segment for segments.build.
 *
 * It has no period bar, so it offers the top bar's Export itself, its About lines saying what day the figures are to.
 */
const props = defineProps<{
    asOf: string | null;
    /** The warehouse couldn't be read: no shares, no All Members row, no cadences. */
    unavailable: boolean;
    baseline: SegmentBaseline | null;
    segments: SegmentCompareRow[];
    cadences: SegmentCadence[] | null;
    canBuild: boolean;
}>();

const MAX_PICKS = 4;

/** v1.1 `segments.html`: Average Order in sen (`fmt.m2`); sales and Room to Grow, aggregates, in whole ringgit (`fmt.m`). */
const money = (sen: number): string => formatMoney(Math.round(sen), 'MYR');
const wholeMoney = (sen: number): string => formatMoneyWhole(sen, 'MYR');
const visits = (perMonth: number): string => formatFixed(perMonth, 1);
const dash = '—';
/** v1.1's reason for a missing Sales a Month (`NOSALES`), on hover. */
const noSales = (): string => __('No visits a month recorded, so no sales a month');
const segmentHref = (segment: SegmentCompareRow): string | null => (props.canBuild ? rememberedLink(`/segments/${segment.id}`) : null);

/** Segments the run gave figures, with Members and a Visit: the ones a ranking or the map can place. */
const measured = computed(() => props.segments.filter((segment) => segment.figures && (segment.members ?? 0) > 0));

// ---- Best Performing Segments: the top five by the tab's figure, one figure beside it.

type Ranking = 'sales' | 'members' | 'room';

/** The tab is kept for the session, as v1.1's `cdp.stop`. */
const ranking = useSessionChoice<Ranking>('cdp.segments.top', ['sales', 'members', 'room'], 'sales');

/** Room to Grow: the extra sales a month if every Member ordered once more a month (Members × Average Order). */
const room = (segment: SegmentCompareRow): number | null => (segment.members === null || segment.spendPerVisit === null ? null : segment.members * segment.spendPerVisit);

const rankings = computed(() => ({
    sales: {
        label: __('Sales a Month'),
        description: __('Segments ranked by what their members spend in a month'),
        of: (segment: SegmentCompareRow) => segment.salesPerMonth,
        show: wholeMoney,
        beside: __('Members'),
        besideOf: (segment: SegmentCompareRow) => (segment.members === null ? dash : formatNumber(segment.members)),
        besideTip: (): string | undefined => undefined,
    },
    members: {
        label: __('Members'),
        description: __('Segments ranked by how many members they match'),
        of: (segment: SegmentCompareRow) => segment.members,
        show: formatNumber,
        beside: __('Sales a Month'),
        besideOf: (segment: SegmentCompareRow) => (segment.salesPerMonth ? wholeMoney(segment.salesPerMonth) : dash),
        besideTip: (segment: SegmentCompareRow) => (segment.salesPerMonth ? undefined : noSales()),
    },
    room: {
        label: __('Room to Grow'),
        description: __('Segments ranked by extra sales if every member ordered once more a month'),
        of: room,
        show: wholeMoney,
        beside: __('Sales a Month'),
        besideOf: (segment: SegmentCompareRow) => (segment.salesPerMonth ? wholeMoney(segment.salesPerMonth) : dash),
        besideTip: (segment: SegmentCompareRow) => (segment.salesPerMonth ? undefined : noSales()),
    },
}));

const rankOptions = computed(() => (['sales', 'members', 'room'] as const).map((value) => ({ value, label: rankings.value[value].label })));

const topRows = computed<RankRow[]>(() => {
    const chosen = rankings.value[ranking.value];
    const top = props.segments
        .filter((segment) => (chosen.of(segment) ?? 0) > 0)
        .sort((a, b) => (chosen.of(b) ?? 0) - (chosen.of(a) ?? 0) || a.name.localeCompare(b.name))
        .slice(0, 5);
    const most = Math.max(1, ...top.map((segment) => chosen.of(segment) ?? 0));

    return top.map((segment) => ({
        key: segment.id,
        name: segment.name,
        bar: (chosen.of(segment) ?? 0) / most,
        value: chosen.show(chosen.of(segment) ?? 0),
        support: chosen.besideOf(segment),
        supportTip: chosen.besideTip(segment),
        href: segmentHref(segment),
    }));
});

// ---- Visit Cadence: every Member in one cadence, so the shares add up to 100%.

type CadenceMeasure = 'members' | 'sales';

/** The tab is kept for the session, as v1.1's `cdp.srhy`. */
const cadenceMeasure = useSessionChoice<CadenceMeasure>('cdp.segments.cadence', ['members', 'sales'], 'members');

/** Most frequent first, darkest first: the design system's heat steps on Beely Blue, the axis grey for not known yet. */
const CADENCE_COLORS: Record<SegmentCadence['key'], string> = {
    weekly: 'var(--data-1)',
    fortnightly: 'var(--heat-5)',
    monthly: 'var(--heat-4)',
    occasional: 'var(--heat-3)',
    not_known_yet: 'var(--axis)',
};

const cadenceTotals = computed(() => ({
    members: (props.cadences ?? []).reduce((sum, cadence) => sum + cadence.members, 0),
    sales: (props.cadences ?? []).reduce((sum, cadence) => sum + cadence.salesPerMonth, 0),
}));

const memberShare = (cadence: SegmentCadence): number | null => (cadenceTotals.value.members === 0 ? null : cadence.members / cadenceTotals.value.members);
const salesShare = (cadence: SegmentCadence): number | null => (cadenceTotals.value.sales === 0 ? null : cadence.salesPerMonth / cadenceTotals.value.sales);
const share = (ratio: number | null): string => (ratio === null ? dash : formatShare(ratio));

const cadenceParts = computed(() =>
    (props.cadences ?? [])
        .map((cadence) => ({ cadence, share: (cadenceMeasure.value === 'sales' ? salesShare(cadence) : memberShare(cadence)) ?? 0 }))
        .filter((part) => part.share > 0),
);

const cadenceRows = computed<RankRow[]>(() => {
    const mine = cadenceMeasure.value === 'sales' ? salesShare : memberShare;
    const other = cadenceMeasure.value === 'sales' ? memberShare : salesShare;
    const rows = [...(props.cadences ?? [])].sort((a, b) => (mine(b) ?? 0) - (mine(a) ?? 0));
    const most = Math.max(0.0001, ...rows.map((cadence) => mine(cadence) ?? 0));

    return rows.map((cadence) => ({
        key: cadence.key,
        name: cadenceLabel(cadence.key),
        bar: (mine(cadence) ?? 0) / most,
        value: share(mine(cadence)),
        support: share(other(cadence)),
        swatch: CADENCE_COLORS[cadence.key],
        tip: __(':members members, :sales a month', { members: formatNumber(cadence.members), sales: wholeMoney(cadence.salesPerMonth) }),
        href: cadence.href,
    }));
});

const cadenceAria = computed(() =>
    cadenceParts.value.map((part) => __(':name :share', { name: cadenceLabel(part.cadence.key), share: formatShare(part.share) })).join(', '),
);

// ---- The map and Compare Segments: up to four picks, each in its Compare colour (v1.1 `COMPARE_COLORS`), so a pick
// reads the same here as on every trend page's Compare.

/** The three largest with figures to start (the prototype opens on three picks). */
const picks = ref<number[]>(
    measured.value
        .filter((segment) => segment.visitsPerMonth !== null)
        .slice(0, 3)
        .map((segment) => segment.id),
);

/** Each pick keeps its colour slot while picked; a new pick takes the first slot free (`keepSlots`). */
const slots = ref<Record<string, number>>(keepSlots({}, picks.value.map(String)));
const colors = computed<Record<number, string>>(() => Object.fromEntries(picks.value.map((id) => [id, compareColor(slots.value[String(id)])])));

function toggle(id: number): void {
    if (picks.value.includes(id)) {
        picks.value = picks.value.filter((other) => other !== id);
    } else if (picks.value.length < MAX_PICKS) {
        picks.value = [...picks.value, id];
    } else {
        return;
    }

    slots.value = keepSlots(slots.value, picks.value.map(String));
}

const points = computed<MapPoint[]>(() =>
    measured.value
        .filter((segment) => segment.visitsPerMonth !== null && segment.visitsPerMonth > 0 && segment.spendPerVisit !== null)
        .map((segment) => ({
            id: segment.id,
            name: segment.name,
            x: segment.visitsPerMonth ?? 0,
            y: (segment.spendPerVisit ?? 0) / 100,
            size: segment.members ?? 0,
            color: colors.value[segment.id] ?? null,
            rows: [
                [__('Members'), formatNumber(segment.members ?? 0)],
                [__('Visits a Month'), visits(segment.visitsPerMonth ?? 0)],
                [__('Average Order'), money(segment.spendPerVisit ?? 0)],
                [__('Sales a Month'), wholeMoney(segment.salesPerMonth ?? 0)],
            ],
        })),
);

const picked = computed(() => picks.value.map((id) => props.segments.find((segment) => segment.id === id)).filter((segment) => segment !== undefined));

/** Add to Compare: the Segments with figures not yet picked. */
const addOptions = computed(() => measured.value.filter((segment) => !picks.value.includes(segment.id)).map((segment) => ({ value: segment.id, label: segment.name })));

const adding = computed<number>({
    get: () => 0,
    set: (id) => toggle(id),
});

type CompareMeasure = (segment: SegmentCompareRow) => number | null;

const compareMeasures: CompareMeasure[] = [(segment) => segment.members, (segment) => segment.visitsPerMonth, (segment) => segment.spendPerVisit];

/** The highest figure in each column, among two or more picks. */
const tops = computed(() =>
    compareMeasures.map((measure) => {
        const values = picked.value.map(measure).filter((value): value is number => value !== null);

        return picked.value.length > 1 && values.length > 0 ? Math.max(...values) : null;
    }),
);

/** A pick's figures; a missing Visits a Month says why on hover, as v1.1's. */
function compareCells(segment: SegmentCompareRow): { text: string; top: boolean; tip?: string }[] {
    return compareMeasures.map((measure, index) => {
        const value = measure(segment);
        const text = value === null ? dash : index === 0 ? formatNumber(value) : index === 1 ? visits(value) : money(value);
        const tip = value === null && index === 1 ? __('No visits a month recorded, so this segment is not on the map') : undefined;

        return { text, top: value !== null && value === tops.value[index], tip };
    });
}

useExportPage(() => [
    ...(props.asOf ? [{ label: __('As of'), value: formatDate(props.asOf) }] : []),
    { label: __('Exported'), value: formatDateTime(new Date().toISOString()) },
]);

const compareTable = useTemplateRef<HTMLElement>('compareTable');

/** Compare Segments in the page's Excel export: All Members, then each pick. */
useExportSection(
    () => ({
        columns: [__('Segment'), __('Members'), __('Visits a Month'), __('Average Order')],
        rows: [
            ...(props.baseline
                ? [
                      [
                          textCell(__('All Members')),
                          figureCell(formatNumber(props.baseline.members)),
                          figureCell(props.baseline.visitsPerMonth === null ? dash : visits(props.baseline.visitsPerMonth)),
                          figureCell(props.baseline.spendPerVisit === null ? dash : money(props.baseline.spendPerVisit)),
                      ],
                  ]
                : []),
            ...picked.value.map((segment) => [textCell(segment.name), ...compareCells(segment).map((cell) => figureCell(cell.text))]),
        ],
    }),
    () => compareTable.value,
);
</script>

<template>
    <CdpLayout :title="__('Segment Performance')">
        <PageBar v-if="canBuild">
            <Link href="/segments/library" class="page-btn page-btn--sec" data-test="all-segments">{{ __('All Segments') }}<IconChevronRight aria-hidden="true" /></Link>
            <Link href="/segments/create" class="page-btn" data-test="add-segment"><IconPlus aria-hidden="true" />{{ __('Add Segment') }}</Link>
        </PageBar>

        <p v-if="unavailable" class="chart-note" data-test="compare-unavailable">
            {{ __('The figures for all your Members couldn\'t be read just now, so the Visit Cadences and the All Members row are missing. Try again in a few minutes.') }}
        </p>

        <Panel v-if="segments.length === 0" :title="__('Segment Performance')">
            <div class="data-tbl-empty" data-test="compare-empty">
                <p class="font-semibold text-(--ink)">{{ __('No segments yet') }}</p>
                <p class="mt-1">{{ __('A segment groups members by what they do, to message or compare.') }}</p>
            </div>
        </Panel>

        <template v-else>
            <div class="@container">
                <div class="panel-pair">
                <Panel :title="__('Best Performing Segments')" :description="rankings[ranking].description" data-test="top-segments">
                    <template #actions>
                        <SegmentedSwitch v-model="ranking" :options="rankOptions" :aria-label="__('Best Performing Segments ranking')" />
                    </template>
                    <RankTable v-if="topRows.length > 0" :rows="topRows" :heads="[__('Segment'), rankings[ranking].label, rankings[ranking].beside]" />
                    <p v-else class="data-tbl-empty">{{ __('No segment has figures yet. They come with each segment\'s next daily run.') }}</p>
                </Panel>

                <Panel :title="__('Visit Cadence')" :description="__('Every member has one visit cadence, so the bar adds up to 100%')" data-test="cadences">
                    <template #actions>
                        <SegmentedSwitch
                            v-model="cadenceMeasure"
                            :options="[
                                { value: 'members', label: __('Members') },
                                { value: 'sales', label: __('Sales a Month') },
                            ]"
                            :aria-label="__('Visit Cadence measure')"
                        />
                    </template>
                    <template v-if="cadences && cadenceTotals.members > 0">
                        <div class="dist-bar" role="img" :aria-label="cadenceAria">
                            <i
                                v-for="part in cadenceParts"
                                :key="part.cadence.key"
                                :style="{ width: `${part.share * 100}%`, background: CADENCE_COLORS[part.cadence.key] }"
                                :title="`${cadenceLabel(part.cadence.key)}: ${formatShare(part.share)}`"
                            />
                        </div>
                        <RankTable
                            :rows="cadenceRows"
                            :heads="[
                                __('Visit Cadence'),
                                cadenceMeasure === 'sales' ? __('Share of Sales') : __('Share of Members'),
                                cadenceMeasure === 'sales' ? __('Share of Members') : __('Share of Sales'),
                            ]"
                        />
                    </template>
                    <p v-else class="data-tbl-empty">{{ __('The visit cadences come with the warehouse\'s next build.') }}</p>
                </Panel>
                </div>
            </div>

            <div class="@container">
                <div class="panel-pair">
                <Panel :title="__('Visits and Average Order')" :description="__('Each bubble is a segment, sized by members')">
                    <ValueMap
                        v-if="points.length > 0"
                        :points="points"
                        :noun="__('Segment')"
                        :x-label="__('Visits a Month')"
                        :y-label="__('Average Order')"
                        :x-tick="(value: number) => formatDecimal(value, 2)"
                        :y-tick="(value: number) => __('RM :amount', { amount: formatDecimal(value) })"
                        :x-base="1"
                        :y-base="10"
                        @toggle="(id) => toggle(id as number)"
                    />
                    <p v-else class="data-tbl-empty" data-test="map-empty">{{ __('No segment\'s members visited in the 91 days, so there is nothing to map yet.') }}</p>
                </Panel>

                <Panel :title="__('Compare Segments')" :description="__('Up to four segments, picked by name or from the map')" data-test="compare-segments">
                    <template #actions>
                        <ChoicePill
                            v-model="adding"
                            small
                            :label="__('Add to Compare')"
                            :name="__('Add to Compare')"
                            :options="addOptions"
                            :chevron="true"
                            :title="picks.length >= MAX_PICKS ? __('Four picked: remove one to add another') : undefined"
                            :disabled="picks.length >= MAX_PICKS || addOptions.length === 0"
                            test-id="add-compare"
                        />
                    </template>
                    <div class="data-tbl-wrap @container">
                        <div ref="compareTable" class="cmp-tbl" data-test="compare-table">
                            <div class="cmp-tbl-head">
                                <span>{{ __('Segment') }}</span>
                                <span class="r">{{ __('Members') }}</span>
                                <span class="r">{{ __('Visits a Month') }}</span>
                                <span class="r">{{ __('Average Order') }}</span>
                                <span />
                            </div>
                            <div v-if="baseline" class="cmp-tbl-row cmp-tbl-base" data-test="compare-base">
                                <span class="cmp-tbl-name"><span>{{ __('All Members') }}</span></span>
                                <span class="cmp-tbl-cell">{{ formatNumber(baseline.members) }}</span>
                                <span class="cmp-tbl-cell">{{ baseline.visitsPerMonth === null ? dash : visits(baseline.visitsPerMonth) }}</span>
                                <span class="cmp-tbl-cell">{{ baseline.spendPerVisit === null ? dash : money(baseline.spendPerVisit) }}</span>
                                <span />
                            </div>
                            <div v-for="segment in picked" :key="segment.id" class="cmp-tbl-row cmp-tbl-pick" :data-test="`pick-${segment.id}`">
                                <span class="cmp-tbl-name">
                                    <i :style="{ background: colors[segment.id] }" aria-hidden="true" />
                                    <Link v-if="canBuild" :href="rememberedLink(`/segments/${segment.id}`)" :title="segment.name">{{ segment.name }}</Link>
                                    <span v-else :title="segment.name">{{ segment.name }}</span>
                                </span>
                                <span v-for="(cell, index) in compareCells(segment)" :key="index" class="cmp-tbl-cell" :class="{ 'is-top': cell.top }">
                                    <b :title="cell.tip ?? (cell.top ? __('Highest of the picked segments') : undefined)" :aria-label="cell.tip">{{ cell.text }}</b>
                                </span>
                                <button type="button" class="cmp-tbl-drop" :aria-label="__('Remove :name from the comparison', { name: segment.name })" :data-test="`drop-${segment.id}`" @click="toggle(segment.id)">
                                    <IconX aria-hidden="true" />
                                </button>
                            </div>
                        </div>
                    </div>
                </Panel>
                </div>
            </div>

            <p v-if="asOf" class="chart-note" data-test="as-of">
                {{ __('Figures from each segment\'s latest run, over the 91 days to :date.', { date: formatDate(asOf) }) }}
            </p>
        </template>
    </CdpLayout>
</template>
