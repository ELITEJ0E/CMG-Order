<script setup lang="ts">
import { computed } from 'vue';
import AnalyticsEmpty from '@/components/analytics/AnalyticsEmpty.vue';
import OutletFilter from '@/components/analytics/OutletFilter.vue';
import PeriodPicker from '@/components/analytics/PeriodPicker.vue';
import ContributionPartsCard from '@/components/measure/ContributionPartsCard.vue';
import type { ContributionPartsRow } from '@/components/measure/ContributionPartsCard.vue';
import KpiCard from '@/components/page/KpiCard.vue';
import { contributionCard, partName } from '@/contribution';
import type { ContributionFigure } from '@/contribution';
import { __ } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import type { AnalyticsBase, ContributionPart, ContributionReading, OutletChoice } from '@/types/cdp';

/**
 * Member Contribution (CDP hi-fi v1.0 `contribution.html`, adopted 17 Nov; HITL 3 group A, A3): how much of the
 * business comes from Members, and how Members spend against guests, at the outlets picked. Four figure cards, each
 * opening its page; then Order Channels and Order Types side by side, every part shown; then Outlets, the weakest
 * first. Each card by part has a Sales and an AOV view. Gross Sales throughout (ADR-039). Totals only, never a Member.
 */
const props = defineProps<
    AnalyticsBase & {
        outlets?: OutletChoice;
        contribution?: ContributionReading;
        outletNames?: Record<string, string>;
    }
>();

const CARDS: ContributionFigure[] = ['share', 'memberSales', 'guestSales', 'memberAov'];

const cards = computed(() => {
    const { contribution: reading, period } = props;

    return reading && period ? CARDS.map((key) => contributionCard(key, reading, period, props.outlets?.picked)) : [];
});

/** A part's rows: those with orders in the chosen dates, each against the period before. */
function rowsOf(part: ContributionPart): ContributionPartsRow[] {
    return (props.contribution?.breakdown[part] ?? [])
        .filter((row) => row.now.orders > 0)
        .map((row) => ({ key: row.key, name: partName(part, row.key, { outlets: props.outletNames }), now: row.now, before: row.before }));
}
</script>

<template>
    <CdpLayout :title="__('Member Contribution')">
        <AnalyticsEmpty v-if="unavailable || !period || !asOf || !firstOrderOn || !contribution || !outlets" :unavailable="unavailable" />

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
                        :basis="card.basis"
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
                    <ContributionPartsCard
                        :title="__('Order Channels')"
                        :column="__('Order Channel')"
                        :noun="__('Order Channels')"
                        :rows="rowsOf('channel')"
                        :compared="contribution.before !== null"
                        data-test="contribution-channels"
                    />
                    <ContributionPartsCard
                        :title="__('Order Types')"
                        :column="__('Order Type')"
                        :noun="__('Order Types')"
                        :rows="rowsOf('orderType')"
                        :compared="contribution.before !== null"
                        data-test="contribution-types"
                    />
                </div>
            </div>

            <ContributionPartsCard
                :title="__('Outlets')"
                :column="__('Outlet')"
                :noun="__('Outlets')"
                :rows="rowsOf('outlet')"
                :compared="contribution.before !== null"
                open
                data-test="contribution-outlets"
            />
        </template>
    </CdpLayout>
</template>
