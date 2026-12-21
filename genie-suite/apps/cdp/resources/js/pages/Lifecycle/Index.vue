<script setup lang="ts">
import { computed } from 'vue';
import { memberTrendCards } from '@/analytics';
import AcquisitionFunnel from '@/components/analytics/AcquisitionFunnel.vue';
import AnalyticsEmpty from '@/components/analytics/AnalyticsEmpty.vue';
import CohortRetention from '@/components/analytics/CohortRetention.vue';
import AcquisitionGuide from '@/components/analytics/guides/AcquisitionGuide.vue';
import CohortGuide from '@/components/analytics/guides/CohortGuide.vue';
import RecencyGuide from '@/components/analytics/guides/RecencyGuide.vue';
import OutletFilter from '@/components/analytics/OutletFilter.vue';
import PeriodPicker from '@/components/analytics/PeriodPicker.vue';
import RecencyBands from '@/components/analytics/RecencyBands.vue';
import HowToButton from '@/components/page/HowToButton.vue';
import HowToRead from '@/components/page/HowToRead.vue';
import KpiCard from '@/components/page/KpiCard.vue';
import Panel from '@/components/page/Panel.vue';
import { __ } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import { periodSearch } from '@/periodScope';
import type { AnalyticsBase, JoinCohort, LifecycleStageRow, LifecycleTrends, OutletChoice } from '@/types/cdp';

/**
 * Member Trends (slice 12; CDP hi-fi `lifecycle.html`): six figures over the period with their change against the
 * one before, the Acquisition Funnel beside the Recency Distribution, and how each month's joiners keep coming back.
 * New Members and the Second-Order Rate follow the outlets picked, by where each Member joined (HITL 16); the rest
 * are the brand's, as the prototype draws them. Totals only, never a Member.
 */
const props = defineProps<
    AnalyticsBase & {
        stages?: LifecycleStageRow[];
        trends?: LifecycleTrends;
        cohorts?: JoinCohort[];
        outlets?: OutletChoice;
        /** The programme's tier names by code, for a Recency band's drawer. */
        tierNames: Record<string, string>;
    }
>();

/** Member Trends' figure cards, in the prototype's order; Home shows two of them (`memberTrendCards`). */
const ORDER = ['active', 'active-rate', 'new', 'second-order', 'lapsing', 'total'] as const;

const cards = computed(() => {
    if (!props.period || !props.trends) {
        return [];
    }

    const all = memberTrendCards(props.period, props.stages ?? [], props.trends, props.outlets?.picked);

    return ORDER.map((key) => all[key]).filter((card) => card !== undefined);
});
</script>

<template>
    <CdpLayout :title="__('Member Trends')">
        <AnalyticsEmpty v-if="unavailable || !period || !asOf || !firstOrderOn || !stages || !trends || !outlets" :unavailable="unavailable" />

        <template v-else>
            <PeriodPicker :period="period" :first-order-on="firstOrderOn" :as-of="asOf" compare>
                <OutletFilter :choice="outlets" />
            </PeriodPicker>

            <div class="@container">
                <div class="kpi-grid" data-test="kpis">
                    <KpiCard
                        v-for="card in cards"
                        :key="card.key"
                        :label="card.label"
                        :tooltip="card.tooltip"
                        :value="card.value"
                        :change="card.change"
                        :against="card.against"
                        :note="card.note"
                        :spark="card.spark"
                        :href="card.href"
                        :data-test="`kpi-${card.key}`"
                    />
                </div>
            </div>

            <div class="@container">
                <div class="panel-pair">
                    <Panel
                        :title="__('Acquisition Funnel')"
                        :tooltip="__('The period\'s orders, how many carried a Member, and how many Members ordered.')"
                        :href="`/lifecycle/acquisition-funnel${periodSearch(period.query)}`"
                    >
                        <template #title-end><HowToButton guide="acquisition" /></template>
                        <AcquisitionFunnel :funnel="trends.funnel" />
                    </Panel>
                    <Panel :title="__('Recency Distribution')" :href="`/lifecycle/recency${periodSearch(period.query)}`">
                        <template #title-end><HowToButton guide="recency" /></template>
                        <RecencyBands :stages="stages" :period="period" :tier-names="tierNames" />
                    </Panel>
                </div>
            </div>

            <Panel
                :title="__('Cohort Retention Analysis')"
                :tooltip="__('Of the Members who joined each month, the share who visited in each month after. The Average weighs each month by its Members.')"
            >
                <template #title-end><HowToButton guide="cohorts" /></template>
                <CohortRetention :cohorts="cohorts ?? []" :as-of="asOf" />
            </Panel>

            <HowToRead id="acquisition" :title="__('How to Read the Acquisition Funnel')">
                <AcquisitionGuide :funnel="trends.funnel" :start="period.start" :end="period.end" />
            </HowToRead>
            <HowToRead id="recency" :title="__('How to Read the Recency Distribution')">
                <RecencyGuide :stages="stages" :day="period.end" />
            </HowToRead>
            <HowToRead id="cohorts" :title="__('How to Read the Cohort Retention Analysis')">
                <CohortGuide :cohorts="cohorts ?? []" />
            </HowToRead>
        </template>
    </CdpLayout>
</template>
