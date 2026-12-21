import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import type { ComputedRef } from 'vue';
import { __ } from '@/i18n';
import type { SharedProps } from '@/types/cdp';

/** A channel a Campaign's message goes out on (ADR-046): each Member gets one, on the first that reaches them. */
export type SendChannel = 'whatsapp' | 'sms' | 'push';

/** The order each Member is tried in: reach first (WhatsApp, SMS, push) or cost first (push, WhatsApp, SMS). */
export type ChannelOrderPreset = 'reach' | 'cost';

// Labels for the codes the server sends. Call these during render, like __().

export function sendChannelLabel(channel: SendChannel): string {
    return { whatsapp: __('WhatsApp'), sms: __('SMS'), push: __('Push Notification') }[channel];
}

/** Channels in order, as a line: "WhatsApp, then SMS, then Push Notification". */
export function channelOrderText(channels: SendChannel[]): string {
    return channels.map(sendChannelLabel).join(__(', then '));
}

/** An HH:MM time on a twelve-hour clock, as the prototype writes it: "9:00pm", "12:30am". */
export function clockText(time: string): string {
    const [hour, minute] = time.split(':').map(Number);
    const twelve = hour % 12 === 0 ? 12 : hour % 12;

    return `${twelve}:${String(minute).padStart(2, '0')}${hour < 12 ? 'am' : 'pm'}`;
}

/**
 * An HH:MM time on a twelve-hour clock with no :00 on the hour, as the prototype writes quiet hours and an Automation's
 * set time (`H.hm`): "9pm", "9:30am".
 */
export function shortClockText(time: string): string {
    const [hour, minute] = time.split(':').map(Number);
    const twelve = hour % 12 === 0 ? 12 : hour % 12;

    return `${twelve}${minute ? `:${String(minute).padStart(2, '0')}` : ''}${hour < 12 ? 'am' : 'pm'}`;
}

/** The weekly limit as the page reads it; an older cap over other days as it is, until it is saved again. */
export function capText(messages: number, days: number): string {
    if (days === 7) {
        return __('Up to :count a week', { count: messages });
    }

    return days === 1 ? __('Up to :count a day', { count: messages }) : __('Up to :count every :days days', { count: messages, days });
}

/** The brand a message comes from, as the Member's phone names it: the Tenant's name. */
export function useBrand(): ComputedRef<string> {
    const page = usePage<SharedProps>();

    return computed(() => page.props.auth.tenantName ?? __('Your brand'));
}
