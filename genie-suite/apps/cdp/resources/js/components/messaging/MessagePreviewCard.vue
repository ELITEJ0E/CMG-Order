<script setup lang="ts">
import { IconBell, IconBraces, IconBrandWhatsapp, IconExternalLink, IconMessage, IconPhone, IconArrowBackUp } from '@tabler/icons-vue';
import { computed, ref, watch } from 'vue';
import { __ } from '@/i18n';
import type { SendChannel } from '@/messaging';
import { sendChannelLabel } from '@/messaging';
import type { TemplateButton } from '@/whatsapp';
import MessageText from './MessageText.vue';

/** What a WhatsApp message shows: its header (text or image), text, footer and buttons. */
export type WhatsappMessage = { headerText: string | null; imageUrl: string | null; body: string; footer: string | null; buttons: TemplateButton[] };

/**
 * The written message's preview (CDP prototype v1.1 `wa-model.js` `WA.card`): one card for every written preview,
 * the WhatsApp template's and, from K5, a Campaign's on each of its channels. Under its title, With Details / No
 * Details (a sample Member, or one without the value: offered only where there is a fallback) and { } (the raw
 * fields); the channels as underline tabs, those with something written; then the message as a neutral card, its
 * blanks in the light brand tint. The footer slot holds what goes under it (Preview on Phone).
 */
const props = withDefaults(
    defineProps<{
        whatsapp?: WhatsappMessage | null;
        sms?: string | null;
        push?: { title: string; body: string } | null;
        /** The channels in the order the Campaign tries them; tabs only when there is more than one. */
        channels?: SendChannel[];
        fill?: (key: string) => string | null;
        /** What a Member without the value gets; without it, there is no No Details. */
        fallback?: ((key: string) => string | null) | null;
        title?: string;
        brand: string;
        smsFrom?: string;
    }>(),
    {
        whatsapp: null,
        sms: null,
        push: null,
        channels: () => ['whatsapp', 'sms', 'push'],
        fill: () => null,
        fallback: null,
        title: undefined,
        smsFrom: undefined,
    },
);

const written = computed<SendChannel[]>(() =>
    props.channels.filter((channel) =>
        channel === 'whatsapp' ? (props.whatsapp?.body ?? '').trim() !== '' : channel === 'sms' ? (props.sms ?? '').trim() !== '' : !!(props.push && (props.push.title || props.push.body)),
    ),
);

const channel = ref<SendChannel | null>(written.value[0] ?? null);
watch(written, (now) => {
    if (channel.value === null || !now.includes(channel.value)) {
        channel.value = now[0] ?? null;
    }
});

const mode = ref<'details' | 'none'>('details');
const raw = ref(false);

/** A blank's value as the card is set: the sample Member's, or what a Member without it gets. */
function value(key: string): string | null {
    if (mode.value === 'none' && props.fallback) {
        const fallback = props.fallback(key);

        if (fallback !== null && fallback !== '') {
            return fallback;
        }
    }

    return props.fill(key);
}

const buttons = computed(() => (props.whatsapp?.buttons ?? []).filter((button) => button.text.trim() !== ''));

const BUTTON_ICONS = { voucher: IconExternalLink, url: IconExternalLink, call: IconPhone, optout: IconArrowBackUp };
const CHANNEL_ICONS = { whatsapp: IconBrandWhatsapp, sms: IconMessage, push: IconBell };
</script>

<template>
    <section class="wac" data-test="message-preview">
        <div class="wac-hd">
            <h2 class="wac-t">{{ title ?? __('Preview') }}</h2>
            <div class="wac-r">
                <div v-if="fallback" class="wac-seg" role="group" :aria-label="__('Member details')">
                    <button type="button" :class="{ on: mode === 'details' }" :aria-pressed="mode === 'details'" @click="mode = 'details'">{{ __('With Details') }}</button>
                    <button type="button" :class="{ on: mode === 'none' }" :aria-pressed="mode === 'none'" @click="mode = 'none'">{{ __('No Details') }}</button>
                </div>
                <button
                    type="button"
                    class="wac-raw"
                    :class="{ on: raw }"
                    :aria-pressed="raw"
                    :aria-label="__('Show merge fields')"
                    :title="__('Show merge fields')"
                    data-test="preview-raw"
                    @click="raw = !raw"
                >
                    <IconBraces aria-hidden="true" />
                </button>
            </div>
        </div>

        <template v-if="channel">
            <div v-if="written.length > 1" class="wac-tabs" role="tablist" :aria-label="__('Channel')">
                <button
                    v-for="one in written"
                    :key="one"
                    type="button"
                    role="tab"
                    :class="{ on: one === channel }"
                    :aria-selected="one === channel"
                    :data-test="`preview-tab-${one}`"
                    @click="channel = one"
                >
                    {{ sendChannelLabel(one) }}
                </button>
            </div>

            <div class="wac-msg" :data-test="`preview-${channel}`">
                <div class="wac-snd">
                    <span class="wac-sl">
                        <span class="wac-ic" :class="channel" aria-hidden="true"><component :is="CHANNEL_ICONS[channel]" /></span>
                        <span class="wac-sn">{{ channel === 'sms' ? (smsFrom ?? brand) : brand }}</span>
                    </span>
                    <span class="wac-st">{{ channel === 'push' ? __('Mobile App') : sendChannelLabel(channel) }}</span>
                </div>

                <template v-if="channel === 'whatsapp' && whatsapp">
                    <div v-if="whatsapp.imageUrl" class="wac-img" :style="{ backgroundImage: `url(${JSON.stringify(whatsapp.imageUrl)})` }" role="img" :aria-label="__('Header image')" />
                    <div class="wac-bd">
                        <span v-if="whatsapp.headerText" class="wac-ti"><MessageText :text="whatsapp.headerText" :fill="value" :raw="raw" /></span>
                        <MessageText :text="whatsapp.body" :fill="value" :raw="raw" />
                        <span v-if="whatsapp.footer" class="wac-sg">{{ whatsapp.footer }}</span>
                    </div>
                    <div v-if="buttons.length > 0" class="wac-acts">
                        <span v-for="(button, i) in buttons" :key="i" class="wac-act" :class="{ go: button.kind !== 'optout' }">
                            <component :is="BUTTON_ICONS[button.kind]" aria-hidden="true" />{{ button.text }}
                        </span>
                    </div>
                </template>
                <div v-else-if="channel === 'sms'" class="wac-bd"><MessageText :text="sms ?? ''" :fill="value" :raw="raw" :rich="false" /></div>
                <div v-else class="wac-bd">
                    <span v-if="push?.title" class="wac-ti"><MessageText :text="push.title" :fill="value" :raw="raw" :rich="false" /></span>
                    <MessageText :text="push?.body ?? ''" :fill="value" :raw="raw" :rich="false" />
                </div>
            </div>
        </template>
        <p v-else class="wac-none">{{ __('The message shows here once it is written.') }}</p>

        <slot name="footer" />
    </section>
</template>
