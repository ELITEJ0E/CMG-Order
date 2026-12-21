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
import { __, formatDate, formatNumber } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import { sendChannelLabel } from '@/messaging';
import { comparisonColumnName, comparisonLegend, comparisonLine } from '@/periodScope';
import { countAxis, intervalSteps, periodPoints, pointsLabel } from '@/trend';
import type { AnalyticsBase, ReachableReading } from '@/types/cdp';

/**
 * Reachable Members (CDP v1.1 `reachable-members.html`, gaps W6 MB-25), opened from All Members' Reachable drawer: the
 * Members a Campaign could reach at the end of each day against the period before, with Total Members beside it on the
 * same scale, then by broadcast channel: SMS, WhatsApp, and push with the Mobile App, by consent. A Member can be on
 * several, so each channel's share is of the reachable and the shares add up to more than 100%. A headcount: the figure is the period's last day's, against the
 * day before the period. Totals only, never a Member.
 */
const props = defineProps<
    AnalyticsBase & {
        reading?: ReachableReading;
        /** The Tenant has the Mobile App, so push is a broadcast channel. */
        push: boolean;
    }
>();

const label = __('Reachable Members');

const figure = computed(() => (props.reading ? formatNumber(props.reading.now) : '—'));
const change = computed(() => changeOf(props.reading?.now ?? null, props.reading?.before ?? null, { better: 'higher', rate: false }));
const against = computed(() => (props.period ? comparisonLine(props.period) : undefined));
const note = computed(() => (props.period ? __('on :date', { date: formatDate(props.period.end) }) : undefined));

// ---- Compare with: Total Members, on the figure's own scale.

type Compare = 'total';

const { ticked, tick, figureColor } = useCompareWith<Compare>();
const options = computed(() => [{ key: 'total' as const, label: __('Total Members'), color: figureColor('total') }]);

const lines = computed<TrendLine[]>(() => {
    const reading = props.reading;

    if (!reading) {
        return [];
    }

    return [
        { key: 'reachable', label, color: 'var(--series-1)', values: reading.series.reachable, previous: reading.previous ?? undefined, format: formatNumber, scale: 'figure' },
        ...(ticked.value.includes('total')
            ? [{ key: 'total', label: __('Total Members'), color: figureColor('total'), values: reading.series.total, format: formatNumber, scale: 'figure' as const, axis: countAxis }]
            : []),
    ];
});

// ---- The breakdown: one tab, the broadcast channels.

const part = ref<'channel'>('channel');
const tabs: BreakdownTab<'channel'>[] = [{ value: 'channel', label: __('Broadcast Channels') }];

const rows = computed<BreakdownRow[]>(() =>
    (props.reading?.breakdown.channel ?? []).map((row) => ({ key: row.key, name: sendChannelLabel(row.key), value: row.now, previous: row.before })),
);
</script>

<template>
    <CdpLayout :title="label" :back-href="'/members'">
        <AnalyticsEmpty v-if="unavailable || !period || !asOf || !firstOrderOn || !reading" :unavailable="unavailable" />

        <template v-else>
            <PeriodPicker :period="period" :first-order-on="firstOrderOn" :as-of="asOf" compare />

            <MeasureTrendCard
                :previous-label="comparisonLegend(period)"
                :measure="label"
                :figure="figure"
                :change="change"
                :against="against"
                :note="note"
                :points="periodPoints(period)"
                :label-steps="intervalSteps(period.interval)"
                :lines="lines"
                :axis-label="countAxis"
                :label="pointsLabel(label, period.interval)"
            >
                <template #compare>
                    <CompareToggles :model-value="ticked" :options="options" @update:model-value="tick" />
                </template>
            </MeasureTrendCard>

            <MeasureBreakdownCard
                v-model:tab="part"
                :previous-column="comparisonColumnName(period)"
                :measure="label"
                :tabs="tabs"
                :column="__('Broadcast Channel')"
                :noun="__('Broadcast Channels')"
                :rows="rows"
                :format="formatNumber"
                :compared="reading.before !== null"
                :share="{ label: __('Share of Reachable'), of: reading.now }"
            />
        </template>
    </CdpLayout>
</template>
