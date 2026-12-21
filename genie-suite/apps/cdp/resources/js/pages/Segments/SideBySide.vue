<script setup lang="ts">
import { useExportPage, useExportSection } from '@genie/ui/lib/page-export';
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import Panel from '@/components/page/Panel.vue';
import { figureCell, textCell } from '@/exportCells';
import { __, formatDate, formatDateTime, formatFixed, formatMoney, formatMoneyWhole, formatNumber } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import { rememberedLink } from '@/periodScope';
import { ruleText } from '@/segments';
import type { SegmentRules } from '@/types/cdp';

/**
 * Compare Segments (CDP prototype v1.1 `compare-segments.html`): two to four Segments side by side in equal cards,
 * each with its name (opening the Segment for staff who build Segments), its rule, and its latest run's Members,
 * Visits a Month, Average Order and Sales a Month, each a figure over a bar scaled to the largest of all the
 * Segments, so the cards read against each other. Reached from the top bar's search, under Segment Performance.
 */
type SideSegment = {
    id: number;
    name: string;
    rules: SegmentRules;
    members: number | null;
    visitsPerMonth: number | null;
    /** In sen. */
    spendPerVisit: number | null;
    /** In sen. */
    salesPerMonth: number | null;
    /** Its latest run's as-of date; null before its first run. */
    asOf: string | null;
};

type Figure = 'members' | 'visitsPerMonth' | 'spendPerVisit' | 'salesPerMonth';

const props = defineProps<{
    segments: SideSegment[];
    /** Each figure's largest over every Segment that is not archived: what a full bar is. */
    largest: Record<Figure, number>;
    /** Tier names by code, for rules on a tier. */
    tiers: Record<string, string>;
    asOf: string | null;
    canBuild: boolean;
}>();

const dash = '—';

/**
 * v1.1's four figures and how each reads: visits to one place, Average Order in sen (`fmt.m2`), Sales a Month in whole
 * ringgit (`fmt.m`).
 */
const figures = computed<{ key: Figure; label: string; show: (value: number) => string }[]>(() => [
    { key: 'members', label: __('Members'), show: formatNumber },
    { key: 'visitsPerMonth', label: __('Visits a Month'), show: (value) => formatFixed(value, 1) },
    { key: 'spendPerVisit', label: __('Average Order'), show: (value) => formatMoney(Math.round(value), 'MYR') },
    { key: 'salesPerMonth', label: __('Sales a Month'), show: (value) => formatMoneyWhole(value, 'MYR') },
]);

/** A bar's share of the largest, 0 to 1. */
function bar(segment: SideSegment, figure: Figure): number {
    const value = segment[figure] ?? 0;

    return props.largest[figure] > 0 ? Math.min(1, Math.max(0, value / props.largest[figure])) : 0;
}

function shown(segment: SideSegment, figure: { key: Figure; show: (value: number) => string }): string {
    const value = segment[figure.key];

    return value === null ? dash : figure.show(value);
}

/** One card a column; at least two, as v1.1's grid (`g2` to `g4`). */
const columns = computed(() => Math.max(2, props.segments.length));

useExportPage(() => [
    ...(props.asOf ? [{ label: __('As of'), value: formatDate(props.asOf) }] : []),
    { label: __('Exported'), value: formatDateTime(new Date().toISOString()) },
]);

useExportSection(() =>
    props.segments.length === 0
        ? null
        : {
              columns: [__('Segment'), __('Rule'), ...figures.value.map((figure) => figure.label)],
              rows: props.segments.map((segment) => [
                  textCell(segment.name),
                  textCell(ruleText(segment.rules, props.tiers)),
                  ...figures.value.map((figure) => figureCell(shown(segment, figure))),
              ]),
          },
);
</script>

<template>
    <CdpLayout :title="__('Compare Segments')" back-href="/segments">
        <Panel v-if="segments.length === 0" :title="__('Compare Segments')">
            <p class="data-tbl-empty" data-test="side-empty">{{ __('No segment has figures yet. They come with each segment\'s next daily run.') }}</p>
        </Panel>

        <div v-else class="sbs-grid" :class="{ 'sbs-grid--four': segments.length === 4 }" :style="{ '--sbs-cols': columns }" data-test="side-by-side">
            <Panel v-for="(segment, index) in segments" :key="segment.id" panel-class="sbs-card" :data-test="`side-${segment.id}`">
                <h2 class="midfi-panel-title sbs-name">
                    <Link v-if="canBuild" :href="rememberedLink(`/segments/${segment.id}`)" data-test="side-name">{{ segment.name }}</Link>
                    <span v-else data-test="side-name">{{ segment.name }}</span>
                </h2>
                <p class="sbs-rule" data-test="side-rule">{{ ruleText(segment.rules, tiers) }}</p>

                <div v-for="figure in figures" :key="figure.key" class="sbs-row" :data-test="`side-${figure.key}`">
                    <div class="sbs-l">
                        <span>{{ figure.label }}</span>
                        <b class="tabular-nums">{{ shown(segment, figure) }}</b>
                    </div>
                    <div class="sbs-bar" aria-hidden="true">
                        <span :style="{ width: `${bar(segment, figure.key) * 100}%`, background: `var(--sbs-${index + 1})` }" />
                    </div>
                </div>

                <p class="sbs-as-at">
                    {{ segment.asOf ? __('As at :date', { date: formatDate(segment.asOf) }) : __('Figures come with its first run.') }}
                </p>
            </Panel>
        </div>
    </CdpLayout>
</template>
