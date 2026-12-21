<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { IconFilter } from '@tabler/icons-vue';
import { computed } from 'vue';
import DetailFacts from '@/components/detail/DetailFacts.vue';
import DetailMeta from '@/components/detail/DetailMeta.vue';
import DetailTrendCard from '@/components/detail/DetailTrendCard.vue';
import { Panel } from '@/components/panel';
import type { MetricId } from '@/data/metrics';
import { __ } from '@/i18n';
import { soldThrough, tenure, tenureText } from '@/lib/detail-facts';
import type { DetailFact } from '@/lib/detail-facts';
import { formatDay } from '@/lib/format';
import type { DashboardFilterState } from '@/types/dashboard';
import type { OutletSummaryProps } from '@/types/detail';

/**
 * An outlet's core content (hi-fi v0.1, Outlet Details): its status row, the
 * Outlet Trend and its Profile. Outlet Details puts it under the page's
 * filters; the slide-in under its header. It lays itself out by its
 * own width (`@container detail`), so it is the same at 400px and full width.
 */
const props = defineProps<
    OutletSummaryProps & {
        filters: DashboardFilterState;
        /** Where Filter Dashboard by goes, with this outlet as the filter. */
        filterHref?: string;
    }
>();

/** `OutletSummary::FIGURES` on the server. */
const FIGURES: MetricId[] = ['netSales', 'grossProfit', 'orders', 'aov'];

const status = computed(() =>
    props.outlet.trading
        ? { text: __('Trading'), tone: 'ok' as const }
        : { text: __('Closed'), tone: 'warn' as const },
);

const facts = computed<DetailFact[]>(() => {
    const age = tenure(props.outlet.openedOn, new Date());
    const channels = soldThrough(props.channelMix);

    return [
        { label: __('Region'), value: props.outlet.region ?? __('No region') },
        {
            label: __('Opened'),
            value: formatDay(props.outlet.openedOn),
            sub: age ? tenureText(age) : undefined,
        },
        {
            label: __('Last Report'),
            value: props.outlet.lastReportedDay
                ? formatDay(props.outlet.lastReportedDay)
                : __('No sales reported yet'),
        },
        channels.length > 0
            ? {
                  label: __('Channels'),
                  count: String(channels.length),
                  chips: channels,
              }
            : { label: __('Channels'), value: __('No sales in this period') },
    ];
});
</script>

<template>
    <div class="detail-summary">
        <DetailMeta
            :status="status"
            :parts="[outlet.region ?? __('No region')]"
        >
            <template v-if="filterHref" #action>
                <Link :href="filterHref" class="detail-btn">
                    <IconFilter aria-hidden="true" />
                    {{ __('Filter Dashboard by :name', { name: outlet.name }) }}
                </Link>
            </template>
        </DetailMeta>

        <DetailTrendCard
            :title="__('Outlet Trend')"
            :ids="FIGURES"
            :metrics="metrics"
            :filters="filters"
        />

        <Panel :title="__('Profile')" panel-class="detail-profile">
            <DetailFacts :facts="facts" />
        </Panel>
    </div>
</template>
