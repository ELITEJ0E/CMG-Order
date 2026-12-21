<script setup lang="ts">
import { computed, ref } from 'vue';
import type { AutomationPageFigures, AutomationRunRow } from '@/automationPage';
import { momentText } from '@/campaignPage';
import ChannelBreakdown from '@/components/campaigns/page/ChannelBreakdown.vue';
import Panel from '@/components/page/Panel.vue';
import SegTabs from '@/components/page/SegTabs.vue';
import { __, formatMoney, formatNumber, formatShare, formatYearMonth } from '@/i18n';
import { embedded } from '@/records';

/**
 * An Automation's Breakdown (`campaign-page.js` `pageAuto`, Breakdown; K8c): By Trigger Month, each month's Members
 * first messaged, those who ordered after and the results of the runs that went out in it, from the warehouse; By
 * Broadcast Channel, this month (ChannelBreakdown); and Recent Sends, its latest runs live from the app: whom each
 * fired for, the Moments it skipped by why, and how far its message has gone.
 */
const props = defineProps<{ figures: AutomationPageFigures; recent: AutomationRunRow[]; days: string }>();

const tabs = [
    // The slide-in's narrower card takes the short names (`campaign-page.js` EMBED).
    { key: 'month', label: embedded ? __('By Month') : __('By Trigger Month') },
    { key: 'channel', label: embedded ? __('By Channel') : __('By Broadcast Channel') },
    { key: 'recent', label: embedded ? __('Recent') : __('Recent Sends') },
];
const tab = ref('month');
const dash = '—';

const months = computed(() =>
    (props.figures.months ?? []).map((month) => ({
        key: month.month,
        name: formatYearMonth(month.month),
        messaged: formatNumber(month.messaged),
        ordered: formatNumber(month.ordered),
        rate: month.rate === null ? dash : formatShare(month.rate),
        sales: formatMoney(month.sales, 'MYR'),
        cost: formatMoney(month.cost, 'MYR'),
    })),
);

const monthsSpan = computed(() => {
    const all = props.figures.months ?? [];

    return all.length === 0 ? undefined : all.length === 1 ? formatYearMonth(all[0].month) : __(':from to :until', { from: formatYearMonth(all.at(-1)!.month), until: formatYearMonth(all[0].month) });
});

function skippedText(run: AutomationRunRow): string | null {
    const parts = [
        run.skipped.capped ? __(':count already reached', { count: formatNumber(run.skipped.capped) }) : null,
        run.skipped.stale ? __(':count too late', { count: formatNumber(run.skipped.stale) }) : null,
        run.skipped.changed ? __(':count no longer so', { count: formatNumber(run.skipped.changed) }) : null,
        run.skipped.otherOutlet ? __(':count of other outlets', { count: formatNumber(run.skipped.otherOutlet) }) : null,
    ].filter((part): part is string => part !== null);

    return parts.length ? parts.join(', ') : null;
}

const runs = computed(() =>
    props.recent.map((run) => {
        const queued = (run.counts?.queued ?? 0) + (run.counts?.held ?? 0);

        return {
            id: run.id,
            at: momentText(run.at),
            members: formatNumber(run.members),
            sent: run.counts ? formatNumber(run.counts.sent) : dash,
            skipped: skippedText(run),
            status: run.failure
                ? { text: run.failure, tone: 'status-chip--bad' }
                : !run.delivered
                  ? { text: __('Sending'), tone: 'status-chip--brand' }
                  : queued > 0
                    ? { text: __(':count queued', { count: formatNumber(queued) }), tone: 'status-chip--brand' }
                    : { text: __('Sent'), tone: 'status-chip--good' },
        };
    }),
);

const description = computed(() => {
    switch (tab.value) {
        case 'month':
            return monthsSpan.value;
        case 'channel':
            return __(':days. Each member counts once, on the channel that reached them.', { days: props.days });
        default:
            return __('Its latest sends, as they go out.');
    }
});
</script>

<template>
    <Panel :title="__('Breakdown')" :description="description" data-test="breakdown">
        <template #actions>
            <SegTabs v-model="tab" :tabs="tabs" :label="__('Breakdown')" />
        </template>

        <template v-if="tab === 'month'">
            <p v-if="months.length === 0" class="data-tbl-empty">{{ __('Figures by month fill in after the first Closed Day.') }}</p>
            <div v-else class="data-tbl-wrap">
                <table class="data-tbl data-tbl--card data-tbl--wrap-head" data-test="by-month">
                    <thead>
                        <tr>
                            <th>{{ __('Month') }}</th>
                            <th class="r">{{ __('Messaged') }}</th>
                            <th class="r">{{ __('Ordered After') }}</th>
                            <th class="r">{{ __('Response Rate') }}</th>
                            <th class="r">{{ __('Attributable Sales') }}</th>
                            <th class="r">{{ __('Total Cost') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in months" :key="row.key" :data-test="`month-row-${row.key}`">
                            <td><b>{{ row.name }}</b></td>
                            <td class="r tabular-nums">{{ row.messaged }}</td>
                            <td class="r tabular-nums">{{ row.ordered }}</td>
                            <td class="r tabular-nums">{{ row.rate }}</td>
                            <td class="r tabular-nums">{{ row.sales }}</td>
                            <td class="r tabular-nums">{{ row.cost }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </template>

        <ChannelBreakdown v-else-if="tab === 'channel'" :split="figures.byChannel" :failures="figures.failures" />

        <template v-else>
            <p v-if="runs.length === 0" class="data-tbl-empty">{{ __('Nothing sent yet.') }}</p>
            <div v-else class="data-tbl-wrap">
                <table class="data-tbl data-tbl--card data-tbl--wrap-head" data-test="recent-sends">
                    <thead>
                        <tr>
                            <th>{{ __('Sent') }}</th>
                            <th class="r">{{ __('Members') }}</th>
                            <th class="r">{{ __('Messages Sent') }}</th>
                            <th>{{ __('Skipped') }}</th>
                            <th>{{ __('Status') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in runs" :key="row.id" :data-test="`run-row-${row.id}`">
                            <td><b>{{ row.at }}</b></td>
                            <td class="r tabular-nums">{{ row.members }}</td>
                            <td class="r tabular-nums">{{ row.sent }}</td>
                            <td :class="{ 'text-(--ink3)': !row.skipped }">{{ row.skipped ?? __('None') }}</td>
                            <td><span class="status-chip" :class="row.status.tone" :title="row.status.text">{{ row.status.text }}</span></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </template>
    </Panel>
</template>
