<script setup lang="ts">
import { computed, inject } from 'vue';
import { BUILDER_MESSAGE } from '@/campaignBuilder';
import MessagePreviewCard from '@/components/messaging/MessagePreviewCard.vue';
import { __ } from '@/i18n';
import type { SendChannel } from '@/messaging';

/**
 * The builder's side on Message and Review (`phoneCard`): the plan's message on a phone, on the channels given, its
 * blanks filled with an example Member, the voucher chosen, and the text staff wrote for the rest. `extra` fills what
 * only the page knows (a Campaign's occasion).
 */
const props = defineProps<{ channels: SendChannel[]; extra?: (key: string) => string | null }>();
const { plan, page, template, brand, vouchers } = inject(BUILDER_MESSAGE)!;

const whatsapp = computed(() => {
    const content = template.value?.content;

    return content && plan.channels.includes('whatsapp')
        ? {
              headerText: content.header_type === 'text' ? content.header_text : null,
              imageUrl: content.header_type === 'image' ? content.header_image_url : null,
              body: content.body,
              footer: content.footer,
              buttons: content.buttons,
          }
        : null;
});

function fill(key: string): string | null {
    if (key === 'voucher_name') {
        return vouchers.value?.find((one) => one.id === plan.voucher_id)?.name ?? null;
    }

    const extra = props.extra?.(key);

    if (extra) {
        return extra;
    }

    if (plan.fills[key]?.source === 'text') {
        return plan.fills[key].text || null;
    }

    return page.blanks.find((blank) => blank.key === key)?.example ?? null;
}

const fallback = (key: string): string | null => plan.fills[key]?.fallback || null;
</script>

<template>
    <MessagePreviewCard
        :whatsapp="whatsapp"
        :sms="plan.channels.includes('sms') ? plan.sms_body : null"
        :push="plan.channels.includes('push') ? { title: plan.push_title ?? '', body: plan.push_body ?? '' } : null"
        :channels="channels"
        :fill="fill"
        :fallback="fallback"
        :title="__('Preview')"
        :brand="brand"
        :sms-from="page.composer.brand"
    />
</template>
