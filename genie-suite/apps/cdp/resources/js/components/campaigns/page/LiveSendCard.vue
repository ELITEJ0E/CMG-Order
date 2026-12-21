<script setup lang="ts">
import type { CampaignSend } from '@/campaignPage';
import { momentText, sendName } from '@/campaignPage';
import RailBox from '@/components/campaigns/page/RailBox.vue';
import { __, formatNumber } from '@/i18n';

/**
 * The send going out (`campaign-page.js` `liveBox`), its counts live: queued (held while paused), sent, WhatsApp
 * delivered and failed, the next message after it, and Pause or Resume. The rail's first card on the full page; the
 * first card of the slide-in's one column.
 */
defineProps<{ send: CampaignSend; paused: boolean; next: CampaignSend | null; manage: boolean; busy: boolean }>();
const emit = defineEmits<{ toggle: [] }>();
</script>

<template>
    <RailBox :title="sendName(send)" :sub="send.startedAt ? __('Started :at', { at: momentText(send.startedAt) }) : undefined" data-test="live-send">
        <template #chip>
            <span class="status-chip" :class="paused ? 'status-chip--warn' : 'status-chip--brand'">{{ paused ? __('Paused') : __('Sending') }}</span>
        </template>
        <div class="live-tiles">
            <div data-test="live-queued">
                <span>{{ paused ? __('Held') : __('Queued') }}</span><b>{{ formatNumber((send.counts?.queued ?? 0) + (send.counts?.held ?? 0)) }}</b>
            </div>
            <div data-test="live-sent">
                <span>{{ __('Sent') }}</span><b>{{ formatNumber(send.counts?.sent ?? 0) }}</b>
            </div>
            <div v-if="send.channels.includes('whatsapp')" data-test="live-delivered">
                <span>{{ __('WhatsApp Delivered') }}</span><b>{{ formatNumber(send.counts?.whatsappDelivered ?? 0) }}</b>
            </div>
            <div data-test="live-failed">
                <span>{{ __('Failed') }}</span><b>{{ formatNumber(send.counts?.failed ?? 0) }}</b>
            </div>
        </div>
        <p v-if="paused" class="rail-p">{{ __('Held messages go out when you resume. Messages already sent still arrive.') }}</p>
        <dl v-if="next" class="rail-rows">
            <div>
                <dt>{{ __('Next Message') }}</dt>
                <dd>{{ momentText(next.sendAt) }}</dd>
            </div>
        </dl>
        <div v-if="manage" class="rail-acts">
            <button type="button" class="page-btn page-btn--sec page-btn--sm" :disabled="busy" :data-test="paused ? 'resume' : 'pause'" @click="emit('toggle')">
                {{ paused ? __('Resume') : __('Pause') }}
            </button>
        </div>
    </RailBox>
</template>
