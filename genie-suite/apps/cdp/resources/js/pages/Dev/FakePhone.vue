<script setup lang="ts">
import { Badge } from '@genie/ui/components/badge';
import { Bubble, BubbleContent } from '@genie/ui/components/bubble';
import { Button } from '@genie/ui/components/button';
import { Panel, PanelEmpty } from '@genie/ui/components/panel';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@genie/ui/components/tabs';
import { router, usePoll } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import PushPreview from '@/components/messaging/PushPreview.vue';
import { __, formatDateTime } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import { platformLabel } from '@/members';
import type { FakePhoneConversation, FakePhoneDevice } from '@/types/cdp';

/**
 * The dev-only Fake phone (slice 9, D14): a tab per channel whose gateway is the fake one. Pushes by device (slice 9c),
 * SMS and WhatsApp (K2b) by phone. Newest first throughout: the phone or device with the latest message leads, and
 * its latest message is on top. A channel whose gateway is real is null, and has no tab.
 */
const props = defineProps<{ devices: FakePhoneDevice[] | null; sms: FakePhoneConversation[] | null; whatsapp: FakePhoneConversation[] | null }>();

// New messages arrive as the queue sends a Broadcast.
usePoll(3000, { only: ['devices', 'sms', 'whatsapp'] });

type Channel = 'app' | 'sms' | 'whatsapp';

const channels = computed(() =>
    [
        { key: 'app' as Channel, label: __('App'), count: props.devices?.length ?? 0, latest: props.devices?.[0]?.pushes[0]?.at, on: props.devices !== null },
        { key: 'sms' as Channel, label: __('SMS'), count: props.sms?.length ?? 0, latest: props.sms?.[0]?.messages[0]?.at, on: props.sms !== null },
        { key: 'whatsapp' as Channel, label: __('WhatsApp'), count: props.whatsapp?.length ?? 0, latest: props.whatsapp?.[0]?.messages[0]?.at, on: props.whatsapp !== null },
    ].filter((channel) => channel.on),
);

// Opens on the channel that took the latest message, and stays where staff put it as the page polls.
const latest = [...channels.value].filter((channel) => channel.latest).sort((a, b) => Date.parse(b.latest!) - Date.parse(a.latest!))[0];
const tab = ref<Channel>(latest?.key ?? channels.value[0]?.key ?? 'sms');

const conversations = (channel: Channel): FakePhoneConversation[] => (channel === 'whatsapp' ? props.whatsapp : props.sms) ?? [];

// As when the app is uninstalled: the next push comes back rejected, the device is set inactive, and push-or-SMS
// Broadcasts send the SMS instead (D11).
function reject(token: string): void {
    router.post('/dev/fake-phone/reject', { token }, { preserveScroll: true });
}

type Segment = { text: string; href: string | null };

/** A link with a scheme, or a short domain's opt-out link without one. */
const LINK = /(https?:\/\/\S+|\S+\/o\/[0-9A-Za-z]{10}\b)/;

// A text's links, clickable as a phone makes them, so the opt-out link can be tried on dev (slice 9d). Splitting on a
// captured pattern puts every match at an odd index. A link with no scheme opens over https, as a phone would.
function segments(text: string): Segment[] {
    return text
        .split(LINK)
        .map((part, index) => ({ text: part, href: index % 2 === 1 ? (/^https?:\/\//.test(part) ? part : `https://${part}`) : null }))
        .filter((segment) => segment.text !== '');
}
</script>

<template>
    <CdpLayout :title="__('Fake phone')">
        <p class="text-sm text-muted-foreground">
            {{ __('Only in development: the pushes, SMS and WhatsApp messages the fake gateways took for your Tenant, newest first.') }}
        </p>

        <Tabs v-model="tab" class="gap-4">
            <TabsList class="self-start">
                <TabsTrigger v-for="channel in channels" :key="channel.key" :value="channel.key" :data-test="`tab-${channel.key}`">
                    {{ channel.label }}
                    <Badge v-if="channel.count > 0" variant="secondary">{{ channel.count }}</Badge>
                </TabsTrigger>
            </TabsList>

            <TabsContent value="app">
                <PanelEmpty
                    v-if="!devices?.length"
                    :title="__('No messages yet')"
                    :message="__('Send a test or a Broadcast, and the messages appear here.')"
                    data-test="fake-phone-empty"
                />
                <div v-else class="grid gap-6 md:grid-cols-2 xl:grid-cols-3">
                    <Panel
                        v-for="device in devices"
                        :key="device.token"
                        :title="device.member ?? __('Signed out')"
                        :description="`${platformLabel(device.platform)} · …${device.token.slice(-8)}`"
                        :data-test="`device-${device.token}`"
                    >
                        <template #actions>
                            <Badge v-if="device.rejected" variant="outline">{{ __('Rejects pushes') }}</Badge>
                            <Button v-else variant="ghost" size="sm" data-test="reject" @click="reject(device.token)">{{ __('Uninstall the app') }}</Button>
                        </template>
                        <div class="flex max-h-96 flex-col gap-3 overflow-y-auto">
                            <div v-for="push in device.pushes" :key="push.id" class="flex flex-col gap-1">
                                <PushPreview :push="push" />
                                <span class="px-1 text-xs text-muted-foreground">
                                    {{ formatDateTime(push.at) }}<template v-if="push.opens"> · {{ __('Opens :target', { target: push.opens }) }}</template>
                                </span>
                            </div>
                        </div>
                    </Panel>
                </div>
            </TabsContent>

            <TabsContent v-for="channel in ['sms', 'whatsapp'] as const" :key="channel" :value="channel">
                <PanelEmpty
                    v-if="conversations(channel).length === 0"
                    :title="__('No messages yet')"
                    :message="__('Send a test or a Broadcast, and the messages appear here.')"
                    data-test="fake-phone-empty"
                />
                <div v-else class="grid gap-6 md:grid-cols-2 xl:grid-cols-3">
                    <Panel
                        v-for="conversation in conversations(channel)"
                        :key="conversation.phone"
                        :title="`+${conversation.phone}`"
                        :data-test="`${channel}-${conversation.phone}`"
                    >
                        <div class="flex max-h-96 flex-col gap-3 overflow-y-auto">
                            <Bubble v-for="message in conversation.messages" :key="message.id" variant="muted" align="start">
                                <BubbleContent class="whitespace-pre-line"
                                    ><template v-for="(segment, index) in segments(message.text)" :key="index"
                                        ><a v-if="segment.href" :href="segment.href" target="_blank" rel="noopener" class="underline" data-test="sms-link">{{
                                            segment.text
                                        }}</a
                                        ><template v-else>{{ segment.text }}</template></template
                                    ></BubbleContent
                                >
                                <span class="px-1 text-xs text-muted-foreground">{{ formatDateTime(message.at) }}</span>
                            </Bubble>
                        </div>
                    </Panel>
                </div>
            </TabsContent>
        </Tabs>
    </CdpLayout>
</template>
