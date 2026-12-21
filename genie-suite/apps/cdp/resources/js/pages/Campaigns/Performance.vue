<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { IconPlus } from '@tabler/icons-vue';
import { computed, ref, watch } from 'vue';
import { campaignCard, campaignsSent, formatRoi } from '@/campaignCards';
import type { CampaignCardKey } from '@/campaignCards';
import AnalyticsEmpty from '@/components/analytics/AnalyticsEmpty.vue';
import PeriodPicker from '@/components/analytics/PeriodPicker.vue';
import CostBreakdown from '@/components/campaigns/performance/CostBreakdown.vue';
import MessagingChannels from '@/components/campaigns/performance/MessagingChannels.vue';
import ValueMap from '@/components/charts/ValueMap.vue';
import type { MapPoint } from '@/components/charts/ValueMap.vue';
import DistTable from '@/components/page/DistTable.vue';
import type { DistPart } from '@/components/page/DistTable.vue';
import EmptyCard from '@/components/page/EmptyCard.vue';
import KpiCard from '@/components/page/KpiCard.vue';
import Panel from '@/components/page/Panel.vue';
import RankTable from '@/components/page/RankTable.vue';
import type { RankRow } from '@/components/page/RankTable.vue';
import SegmentedSwitch from '@/components/page/SegmentedSwitch.vue';
import { __, formatMoney, formatMoneyWhole, formatNumber } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import { periodSearch } from '@/periodScope';
import { openRecord } from '@/records';
import type { AnalyticsBase, CampaignMeasure, CampaignOutreachRow, CampaignOverview } from '@/types/cdp';

/**
 * Campaign Performance (CDP prototype v1.1 `campaign-performance.html`; K9): what the Campaigns and Automations that
 * sent in the chosen dates did, against the period before. A period counts the sends that went out in it, by their send
 * day, with everything credited to each so far; Overall ROI is sales less the whole cost, over it (HITL 93). The four
 * cards and Cost Breakdown open their figures' pages over the same dates.
 */
const props = defineProps<
    AnalyticsBase & {
        hasCampaigns: boolean;
        mobileApp: boolean;
        canManage: boolean;
        performance?: CampaignOverview;
    }
>();

const money = (sen: number): string => formatMoney(sen, 'MYR');
const ringgit = (sen: number): string => formatMoneyWhole(sen, 'MYR');
/** Overall ROI as the prototype prints it: what each RM 1 of cost brought back after the cost, "RM 4.78". */
const roi = formatRoi;
const none = __('No campaigns sent in these dates.');

/** The two kinds keep their colours wherever the page splits them (`ONE`, `AUTO`): the chart line and the second series. */
const CAMPAIGN_COLOR = 'var(--series-1)';
const AUTOMATION_COLOR = 'var(--d1)';
const pale = (color: string): string => `color-mix(in srgb, ${color} 22%, var(--card-bg))`;

const sent = computed(() => (props.performance ? campaignsSent(props.performance) : false));
const query = computed(() => periodSearch(props.period?.query ?? {}));

function measureHref(measure: CampaignMeasure): string {
    return `/campaigns/performance/${measure}${query.value}`;
}

// ---- Row 1: four cards, each opening its figure's page (`cards-campaigns.js` `kpi`).

const CARDS: CampaignCardKey[] = ['roi', 'sales', 'messaged', 'rate'];

const cards = computed(() => {
    const { performance, period } = props;

    return performance && period ? CARDS.map((key) => campaignCard(key, performance, period)) : [];
});

// ---- Row 2: Cost and Sales, one bubble a Campaign or Automation with both; Top 5 Performers.

const outreach = computed(() => props.performance?.outreach ?? []);
const colorOf = (row: CampaignOutreachRow): string => (row.automation ? AUTOMATION_COLOR : CAMPAIGN_COLOR);

const mapPoints = computed<MapPoint[]>(() =>
    outreach.value
        .filter((row) => row.cost > 0 && row.sales > 0)
        .map((row) => ({
            id: row.key,
            name: row.automation ? __(':name (Automation)', { name: row.name }) : row.name,
            x: row.cost / 100,
            y: row.sales / 100,
            size: 1,
            color: colorOf(row),
            rows: [
                [__('Total Cost'), money(row.cost)],
                [__('Attributable Sales'), money(row.sales)],
                [__('Overall ROI'), roi(row.roi)],
            ],
        })),
);

const mapKeys = computed(() => {
    const drawn = outreach.value.filter((row) => row.cost > 0 && row.sales > 0);

    return [
        ...(drawn.some((row) => !row.automation) ? [{ label: __('Campaigns'), color: CAMPAIGN_COLOR }] : []),
        ...(drawn.some((row) => row.automation) ? [{ label: __('Automations'), color: AUTOMATION_COLOR }] : []),
    ];
});

const ringgitTick = (value: number): string => __('RM :amount', { amount: formatNumber(value) });

function openOutreach(key: number | string): void {
    const row = outreach.value.find((candidate) => candidate.key === key);

    if (row) {
        openRecord(row.href);
    }
}

type TopBy = 'roi' | 'sales';
const TOP_KEY = 'cdp.campaigns.top';

function storedTop(): TopBy {
    try {
        return window.sessionStorage.getItem(TOP_KEY) === 'sales' ? 'sales' : 'roi';
    } catch {
        return 'roi';
    }
}

/** The ranking picked, kept for the session as the prototype keeps it. */
const topBy = ref<TopBy>(storedTop());

watch(topBy, (value) => {
    try {
        window.sessionStorage.setItem(TOP_KEY, value);
    } catch {
        // Storage may be off; the ranking still changes.
    }
});

const topOptions = computed(() => [
    { value: 'roi' as const, label: __('Overall ROI') },
    { value: 'sales' as const, label: __('Attributable Sales') },
]);

const topRows = computed<RankRow[]>(() => {
    const by = topBy.value;
    const top = outreach.value
        .filter((row) => row.sales > 0 && (by === 'sales' || row.roi !== null))
        .sort((a, b) => (by === 'sales' ? b.sales - a.sales : (b.roi ?? 0) - (a.roi ?? 0)))
        .slice(0, 5);
    const value = (row: CampaignOutreachRow): number => (by === 'sales' ? row.sales : (row.roi ?? 0));
    const largest = Math.max(...top.map(value), Number.EPSILON);

    return top.map((row) => ({
        key: row.key,
        name: row.name,
        tag: row.automation ? __('Automation') : undefined,
        bar: Math.max(0, value(row)) / largest,
        barColor: pale(colorOf(row)),
        value: by === 'sales' ? ringgit(row.sales) : roi(row.roi),
        support: by === 'sales' ? roi(row.roi) : ringgit(row.sales),
        href: row.href,
    }));
});

const hasAutomations = computed(() => outreach.value.some((row) => row.automation));

/** Attributable Sales between Campaigns and Automations, each opening its list. */
const mixParts = computed<DistPart[]>(() => {
    const campaigns = outreach.value.filter((row) => !row.automation).reduce((sum, row) => sum + row.sales, 0);
    const automations = outreach.value.filter((row) => row.automation).reduce((sum, row) => sum + row.sales, 0);

    return campaigns + automations === 0
        ? []
        : [
              { key: 'campaigns', label: __('Campaigns'), count: campaigns, color: CAMPAIGN_COLOR, sub: ringgit(campaigns), href: '/campaigns' },
              // Automations only when the dates have any, as the prototype's key.
              ...(hasAutomations.value ? [{ key: 'automations', label: __('Automations'), count: automations, color: AUTOMATION_COLOR, sub: ringgit(automations), href: '/automations' }] : []),
          ];
});

</script>

<template>
    <CdpLayout :title="__('Campaign Performance')">
        <EmptyCard
            v-if="!hasCampaigns"
            :title="__('No campaigns yet')"
            :line="__('Send members a message with an offer, or promote one yourself.')"
            :action="canManage ? { label: __('Add Campaign'), href: '/campaigns/create' } : null"
            data-test="no-campaigns"
        />

        <AnalyticsEmpty v-else-if="unavailable || !period || !asOf || !firstOrderOn || !performance" :unavailable="unavailable" />

        <template v-else>
            <PeriodPicker :period="period" :first-order-on="firstOrderOn" :as-of="asOf" compare>
                <template v-if="canManage" #actions>
                    <Link href="/campaigns/create" class="page-btn" data-test="add-campaign"><IconPlus aria-hidden="true" />{{ __('Add Campaign') }}</Link>
                </template>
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
                        :spark="card.spark"
                        :href="card.href"
                        :data-test="`kpi-${card.measure}`"
                    />
                </div>
            </div>

            <div class="@container">
                <div class="panel-pair">
                    <Panel :title="__('Cost and Sales')" :description="mapPoints.length > 0 ? __('Active campaigns in these dates, total cost compared with sales') : undefined" data-test="cost-sales">
                        <ValueMap
                            v-if="mapPoints.length > 0"
                            :points="mapPoints"
                            :noun="__('Campaign')"
                            :x-label="__('Total Cost')"
                            :y-label="__('Attributable Sales')"
                            :aria-label="__('Cost and Sales: total cost against attributable sales, one bubble per campaign')"
                            :x-tick="ringgitTick"
                            :y-tick="ringgitTick"
                            :x-base="10"
                            :y-base="10"
                            :diameter="14"
                            :opens="true"
                            :keys="mapKeys"
                            :ratio="performance.now.roi === null || performance.now.roi <= -1 ? null : performance.now.roi + 1"
                            :ratio-label="performance.now.roi === null ? undefined : __('Average: :roi Overall ROI', { roi: roi(performance.now.roi) })"
                            @toggle="openOutreach"
                        />
                        <p v-else class="data-tbl-empty">{{ none }}</p>
                    </Panel>

                    <Panel
                        :title="__('Top 5 Performers')"
                        :description="
                            sent
                                ? hasAutomations
                                    ? topBy === 'sales'
                                        ? __('Campaigns and automations in these dates, by Attributable Sales')
                                        : __('Campaigns and automations in these dates, by Overall ROI')
                                    : topBy === 'sales'
                                      ? __('Campaigns in these dates, by Attributable Sales')
                                      : __('Campaigns in these dates, by Overall ROI')
                                : undefined
                        "
                        data-test="top-performers"
                    >
                        <template #actions>
                            <SegmentedSwitch v-model="topBy" :options="topOptions" :aria-label="__('Top 5 Performers ranking')" />
                        </template>
                        <template v-if="topRows.length > 0">
                            <DistTable v-if="mixParts.length > 0" :parts="mixParts" keyed />
                            <RankTable
                                :rows="topRows"
                                :heads="[__('Campaign'), topBy === 'sales' ? __('Attributable Sales') : __('Overall ROI'), topBy === 'sales' ? __('Overall ROI') : __('Attributable Sales')]"
                            />
                        </template>
                        <p v-else class="data-tbl-empty">{{ none }}</p>
                    </Panel>
                </div>
            </div>

            <div class="@container">
                <div class="perf-row-3">
                    <Panel
                        :title="__('Cost Breakdown')"
                        :description="sent ? (hasAutomations ? __('Campaigns and automations in this period') : __('Campaigns in this period')) : undefined"
                        :href="sent ? measureHref('total-cost') : undefined"
                        data-test="cost-breakdown"
                    >
                        <CostBreakdown v-if="sent" :performance="performance" :mobile-app="mobileApp" />
                        <p v-else class="data-tbl-empty">{{ none }}</p>
                    </Panel>

                    <Panel :title="__('Messaging Channels')" :description="__('Campaign sends in these dates, each member on one channel')" data-test="messaging-channels">
                        <MessagingChannels :channels="performance.channels" />
                    </Panel>
                </div>
            </div>
        </template>
    </CdpLayout>
</template>
