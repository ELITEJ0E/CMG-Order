<script setup lang="ts">
import { computed, ref } from 'vue';
import type { CampaignPageFigures, CampaignPageProps, CampaignSend, Funnel } from '@/campaignPage';
import { channelSort, dayText, sendName } from '@/campaignPage';
import ChannelBreakdown from '@/components/campaigns/page/ChannelBreakdown.vue';
import Panel from '@/components/page/Panel.vue';
import SegTabs from '@/components/page/SegTabs.vue';
import { __, formatMoney, formatNumber } from '@/i18n';
import { sendChannelLabel } from '@/messaging';
import { embedded } from '@/records';

/**
 * Breakdown (`campaign-page.js` `breakdownCard`): By Send, when there is more than one, each send's Members, orders,
 * sales and cost, adding up to the Campaign's, a send still going out with its status; and By Broadcast Channel
 * (ChannelBreakdown), "By Channel" in the slide-in. Figures are the warehouse's, as of the last Closed Day.
 */
const props = defineProps<{ figures: CampaignPageFigures; sends: CampaignSend[]; today: string; paused: boolean; failedMembers: CampaignPageProps['failedMembers'] }>();

const shown = computed(() => props.sends.filter((send) => send.status === 'sent' || send.status === 'sending'));
const tabs = computed(() => [
    ...(shown.value.length > 1 ? [{ key: 'send', label: __('By Send') }] : []),
    { key: 'channel', label: embedded ? __('By Channel') : __('By Broadcast Channel') },
]);
const picked = ref<string>('send');
const tab = computed(() => (tabs.value.some((one) => one.key === picked.value) ? picked.value : tabs.value[0].key));

const NONE: Funnel = { messaged: 0, orderedAfter: 0, usedVoucher: 0, optedOut: 0, responseRate: null };
const dash = '—';

const sendRows = computed(() => {
    const split = props.figures.bySend;

    return shown.value.map((send) => {
        const funnel = split?.funnel[send.id] ?? NONE;

        return {
            id: send.id,
            name: sendName(send),
            // A send still going out shows its status (`bySendTable`): Sending, or Paused while held.
            status: send.status === 'sending' ? (props.paused ? __('Paused') : __('Sending')) : null,
            date: dayText(send.sendAt.slice(0, 10), props.today),
            channels: channelSort(send.channels).map(sendChannelLabel).join(', '),
            messaged: formatNumber(funnel.messaged),
            sent: send.counts ? formatNumber(send.counts.sent) : dash,
            ordered: formatNumber(funnel.orderedAfter),
            optOuts: formatNumber(funnel.optedOut),
            sales: formatMoney(split?.sales[send.id] ?? 0, 'MYR'),
            cost: formatMoney(split?.cost[send.id] ?? 0, 'MYR'),
        };
    });
});
</script>

<template>
    <Panel
        :title="__('Breakdown')"
        :description="tab === 'send' ? __('The sends add up to the campaign.') : __('Each member counts once, on the channel that reached them.')"
        data-test="breakdown"
    >
        <template v-if="tabs.length > 1" #actions>
            <SegTabs :model-value="tab" :tabs="tabs" :label="__('Breakdown')" @update:model-value="picked = $event" />
        </template>

        <div v-if="tab === 'send'" class="data-tbl-wrap">
            <table class="data-tbl data-tbl--list data-tbl--card" data-test="by-send">
                <thead>
                    <tr>
                        <th>{{ __('Send') }}</th>
                        <th>{{ __('Date') }}</th>
                        <th>{{ __('Channels') }}</th>
                        <th class="r">{{ __('Members Messaged') }}</th>
                        <th class="r">{{ __('Sent') }}</th>
                        <th class="r">{{ __('Ordered After') }}</th>
                        <th class="r">{{ __('Opt-outs') }}</th>
                        <th class="r">{{ __('Attributable Sales') }}</th>
                        <th class="r">{{ __('Messaging Cost') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in sendRows" :key="row.id" :data-test="`send-row-${row.id}`">
                        <td>
                            <b>{{ row.name }}</b>
                            <span v-if="row.status" class="status-chip ml-1.5" :class="paused ? 'status-chip--warn' : 'status-chip--brand'" data-test="send-status">{{ row.status }}</span>
                        </td>
                        <td>{{ row.date }}</td>
                        <td>{{ row.channels }}</td>
                        <td class="r tabular-nums">{{ row.messaged }}</td>
                        <td class="r tabular-nums">{{ row.sent }}</td>
                        <td class="r tabular-nums">{{ row.ordered }}</td>
                        <td class="r tabular-nums">{{ row.optOuts }}</td>
                        <td class="r tabular-nums">{{ row.sales }}</td>
                        <td class="r tabular-nums">{{ row.cost }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <ChannelBreakdown v-else :split="figures.byChannel" :failures="figures.failures" :failed-members="failedMembers" />
    </Panel>
</template>
