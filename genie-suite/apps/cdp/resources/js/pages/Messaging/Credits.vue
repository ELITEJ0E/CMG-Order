<script setup lang="ts">
import { IconBellRinging, IconBrandWhatsapp, IconMessage } from '@tabler/icons-vue';
import { computed } from 'vue';
import MessagingSetupTabs from '@/components/messaging/MessagingSetupTabs.vue';
import SettingNote from '@/components/settings/SettingNote.vue';
import SettingRow from '@/components/settings/SettingRow.vue';
import ViewSection from '@/components/settings/ViewSection.vue';
import { __, formatDateSpan, formatMoney, formatNumber } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import { sendChannelLabel } from '@/messaging';
import type { ChannelSpend } from '@/types/cdp';

/**
 * Message Credits, Messaging Setup's third tab (CDP prototype v1.1 `message-credits.html`, K4). There are no prepaid
 * credits yet (the Campaign plan's decision 3), so the tab shows what was spent instead of what is left: each paid
 * channel this month, the messages it bought at what each costs, and where this month's pace ends. No balance, no Top
 * Up. Push is free, and its row shows only with the Mobile App.
 */
const props = defineProps<{ spend: { from: string; until: string; channels: ChannelSpend[] }; rates: { whatsapp: number | null; sms: number | null } }>();

const ICONS = { whatsapp: IconBrandWhatsapp, sms: IconMessage, push: IconBellRinging };

/** Sen to ringgit with its cents, as the prototype's `F.m2`. */
const money = (sen: number): string => formatMoney(sen, 'MYR');

const total = computed(() => props.spend.channels.reduce((sum, row) => sum + row.sen, 0));
const pace = computed(() => props.spend.channels.reduce((sum, row) => sum + row.pace, 0));

function channelName(row: ChannelSpend): string {
    return row.channel === 'push' ? __('Push Notification') : sendChannelLabel(row.channel);
}

/** What the channel bought, with its rate as v1.1's "(RM 0.38 each)": an SMS's is a part's. */
function bought(row: ChannelSpend): string {
    const messages = formatNumber(row.messages);

    if (row.channel === 'sms') {
        const parts = formatNumber(row.parts ?? 0);

        return props.rates.sms === null
            ? __(':messages SMS (:parts parts), billed as each is sent', { messages, parts })
            : __(':messages SMS (:parts parts, :rate each), billed as each is sent', { messages, parts, rate: money(props.rates.sms) });
    }

    if (row.channel === 'whatsapp') {
        return props.rates.whatsapp === null
            ? __(':messages messages, billed as each is delivered', { messages })
            : __(':messages messages (:rate each), billed as each is delivered', { messages, rate: money(props.rates.whatsapp) });
    }

    return __(':messages notifications, free through your Mobile App', { messages });
}
</script>

<template>
    <CdpLayout :title="__('Messaging Setup')">
        <MessagingSetupTabs />

        <div class="vstack">
            <ViewSection :title="__('Spent This Month')" :scope="__('What messages cost on each channel, :span.', { span: formatDateSpan(spend.from, spend.until) })" data-test="spend">
                <SettingRow v-for="row in spend.channels" :key="row.channel" :label="channelName(row)" stack :data-test="`spend-${row.channel}`">
                    <template #label>
                        <div class="mac-row-l">
                            <span class="id-tile id-tile--more" aria-hidden="true"><component :is="ICONS[row.channel]" /></span>
                            <div>
                                <div class="mac-row-k">{{ channelName(row) }}</div>
                                <div class="mac-row-d">{{ bought(row) }}</div>
                            </div>
                        </div>
                    </template>
                    <b v-if="row.channel === 'push'" class="text-(--good)">{{ __('Free') }}</b>
                    <template v-else>
                        <b class="tabular-nums" data-test="spent">{{ money(row.sen) }}</b>
                        <small class="tabular-nums">{{ __('On pace for :amount by month end', { amount: money(row.pace) }) }}</small>
                    </template>
                </SettingRow>
                <SettingRow :label="__('All Channels')" stack>
                    <b class="tabular-nums" data-test="spent-total">{{ money(total) }}</b>
                    <small class="tabular-nums">{{ __('On pace for :amount by month end', { amount: money(pace) }) }}</small>
                </SettingRow>
            </ViewSection>
            <SettingNote>{{ __('Tests are billed too, so they are counted. Prepaid credits are not set up yet: every send goes ahead.') }}</SettingNote>
        </div>
    </CdpLayout>
</template>
