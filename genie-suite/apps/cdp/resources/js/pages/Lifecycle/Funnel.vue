<script setup lang="ts">
import { computed, ref } from 'vue';
import AcquisitionFunnel from '@/components/analytics/AcquisitionFunnel.vue';
import AnalyticsEmpty from '@/components/analytics/AnalyticsEmpty.vue';
import AcquisitionGuide from '@/components/analytics/guides/AcquisitionGuide.vue';
import PeriodPicker from '@/components/analytics/PeriodPicker.vue';
import RateRankCard from '@/components/measure/RateRankCard.vue';
import type { RateRankRow } from '@/components/measure/RateRankCard.vue';
import HowToButton from '@/components/page/HowToButton.vue';
import HowToRead from '@/components/page/HowToRead.vue';
import Panel from '@/components/page/Panel.vue';
import { __ } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import { comparisonColumnName, periodSearch } from '@/periodScope';
import { salesChannelLabel } from '@/segments';
import type { AnalyticsBase, FunnelPart, FunnelPick, FunnelReading } from '@/types/cdp';

/**
 * The Acquisition Funnel's page (CDP hi-fi v1.0 `acquisition-funnel.html`; HITL 3 group A, A2), opened from Member
 * Trends' card: how many customers the brand gets to know, and where it loses them. The funnel full width, each step
 * against the period before; then Member Share of Orders ranked by outlet and by order channel, ending at a place to
 * fix. With the Mobile App the funnel ends with App Users (HITL 14), and picking its Members group ranks App Use the
 * same way: of the Members who ordered at an outlet or in a channel, the share who used the app. Totals only, never a
 * Member.
 */
const props = defineProps<
    AnalyticsBase & {
        funnel?: FunnelReading;
        outletNames?: Record<string, string>;
    }
>();

const part = ref<FunnelPart>('outlet');
const picked = ref<FunnelPick>('orders');
/** App Use is ranked only when the Tenant has the Mobile App. */
const people = computed(() => picked.value === 'people' && !!props.funnel?.appUse);
const query = computed(() => periodSearch(props.period?.query ?? {}));

const tabs = [
    { value: 'outlet' as const, label: __('Outlets'), column: __('Outlet'), open: true, noun: __('Outlets') },
    { value: 'channel' as const, label: __('Order Channels'), column: __('Order Channel'), noun: __('Order Channels') },
];

const meta = computed(() =>
    people.value
        ? {
              title: part.value === 'outlet' ? __('App Use by Outlet') : __('App Use by Order Channel'),
              tooltip: __('Members with an order who also signed in to the Mobile App, as a share of those Members.'),
              heads: [__('Members'), __('App Users')] as [string, string],
          }
        : {
              title: part.value === 'outlet' ? __('Member Share of Orders by Outlet') : __('Member Share of Orders by Order Channel'),
              tooltip: __('Orders that carried a Member, as a share of all orders.'),
              heads: [__('Orders'), __('Member Orders')] as [string, string],
          },
);

function nameOf(key: string): string {
    if (key === '') {
        return __('Not known');
    }

    return part.value === 'outlet' ? (props.outletNames?.[key] ?? key) : salesChannelLabel(key);
}

const rows = computed<RateRankRow[]>(() => {
    const pairs = people.value
        ? (props.funnel?.appUse?.[part.value] ?? []).map((row) => ({
              key: row.key,
              now: [row.now.members, row.now.appUsers],
              before: row.before && [row.before.members, row.before.appUsers],
          }))
        : (props.funnel?.breakdown[part.value] ?? []).map((row) => ({
              key: row.key,
              now: [row.now.orders, row.now.memberOrders],
              before: row.before && [row.before.orders, row.before.memberOrders],
          }));

    return (
        pairs
            // A part with nothing in the dates is not ranked; the period before only gives it its Previous Period.
            .filter((row) => row.now[0] > 0)
            .map((row) => ({
                key: row.key,
                name: nameOf(row.key),
                base: row.now[0],
                part: row.now[1],
                previous: row.before && row.before[0] > 0 ? row.before[1] / row.before[0] : null,
            }))
    );
});
</script>

<template>
    <CdpLayout :title="__('Acquisition Funnel')" :back-href="`/lifecycle${query}`">

        <AnalyticsEmpty v-if="unavailable || !period || !asOf || !firstOrderOn || !funnel" :unavailable="unavailable" />

        <template v-else>
            <PeriodPicker :period="period" :first-order-on="firstOrderOn" :as-of="asOf" compare />

            <Panel :title="__('Acquisition Funnel')">
                <template #title-end><HowToButton guide="acquisition" /></template>
                <div class="@container">
                    <AcquisitionFunnel v-model:picked="picked" :funnel="funnel.steps.now" :before="funnel.steps.before" full />
                </div>
            </Panel>

            <RateRankCard
                v-model:tab="part"
                :previous-column="comparisonColumnName(period)"
                :title="meta.title"
                :tooltip="meta.tooltip"
                :tabs="tabs"
                :heads="meta.heads"
                :rows="rows"
                :compared="funnel.steps.before !== null"
            />

            <HowToRead id="acquisition" :title="__('How to Read the Acquisition Funnel')">
                <AcquisitionGuide :funnel="funnel.steps.now" :start="period.start" :end="period.end" on-page />
            </HowToRead>
        </template>
    </CdpLayout>
</template>
