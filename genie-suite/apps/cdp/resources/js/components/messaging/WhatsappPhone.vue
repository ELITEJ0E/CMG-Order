<script setup lang="ts">
import { IconArrowBackUp, IconCamera, IconChevronLeft, IconExternalLink, IconMicrophone, IconPhone, IconPhoto, IconPlus, IconRosetteDiscountCheckFilled, IconVideo } from '@tabler/icons-vue';
import { computed } from 'vue';
import { __ } from '@/i18n';
import type { WhatsappMessage } from './MessagePreviewCard.vue';
import MessageText from './MessageText.vue';

/**
 * A WhatsApp message on a phone (CDP prototype v1.1 `wa-model.js` `WA.preview`): the business's chat as the Member
 * sees it, with Meta's notice and the message, its header, text, footer and buttons, each blank filled (`fill`) or
 * shown as itself. `time` is the send time on the phone's clock and the message; `day` the chip over the message.
 */
const props = withDefaults(defineProps<{ message: WhatsappMessage; headerType: 'none' | 'text' | 'image'; brand: string; fill?: (key: string) => string | null; time?: string; day?: string }>(), {
    fill: () => null,
    time: '10:00',
    day: undefined,
});

const buttons = computed(() => props.message.buttons.filter((button) => button.text.trim() !== ''));
const BUTTON_ICONS = { voucher: IconExternalLink, url: IconExternalLink, call: IconPhone, optout: IconArrowBackUp };
</script>

<template>
    <div class="wa-dev" data-test="whatsapp-phone">
        <div class="wa-scr">
            <div class="wa-sb" aria-hidden="true"><span>{{ time }}</span><span class="wa-isl" /><span /></div>
            <div class="wa-hd">
                <IconChevronLeft class="wa-blue" aria-hidden="true" />
                <span class="wa-av" aria-hidden="true">{{ brand.slice(0, 1) }}</span>
                <span class="wa-who">
                    <b>{{ brand }} <IconRosetteDiscountCheckFilled class="wa-ok" :aria-label="__('Verified business')" /></b>
                    <span>{{ __('Business account') }}</span>
                </span>
                <IconVideo class="wa-blue" aria-hidden="true" />
                <IconPhone class="wa-blue" aria-hidden="true" />
            </div>
            <div class="wa-chat">
                <span class="wa-day">{{ day ?? __('Today') }}</span>
                <span class="wa-sys">{{ __('This business uses a secure service from Meta to manage this chat.') }}</span>
                <div class="wa-msg">
                    <div class="wa-bub">
                        <template v-if="headerType === 'image'">
                            <div v-if="message.imageUrl" class="wa-himg" :style="{ backgroundImage: `url(${JSON.stringify(message.imageUrl)})` }" role="img" :aria-label="__('Header image')" />
                            <div v-else class="wa-himg" aria-hidden="true"><IconPhoto /></div>
                        </template>
                        <div v-else-if="headerType === 'text' && message.headerText" class="wa-htxt"><MessageText :text="message.headerText" :fill="fill" blank-class="wa-var" /></div>
                        <div class="wa-body">
                            <MessageText v-if="message.body.trim() !== ''" :text="message.body" :fill="fill" blank-class="wa-var" />
                            <span v-else class="wa-ph">{{ __('Your message shows here') }}</span>
                        </div>
                        <div v-if="message.footer" class="wa-foot">{{ message.footer }}</div>
                        <span class="wa-time">{{ time }}</span>
                    </div>
                    <div v-for="(button, i) in buttons" :key="i" class="wa-btn"><component :is="BUTTON_ICONS[button.kind]" aria-hidden="true" />{{ button.text }}</div>
                </div>
            </div>
            <div class="wa-in" aria-hidden="true"><IconPlus class="wa-blue" /><span class="wa-box" /><IconCamera class="wa-blue" /><IconMicrophone class="wa-blue" /></div>
        </div>
    </div>
</template>
