<script setup lang="ts">
import { IconAlertTriangle, IconCheck, IconLock } from '@tabler/icons-vue';
import { computed, inject, ref, watch } from 'vue';
import { BUILDER_MESSAGE, defaultFill, MEMBER_BLANKS } from '@/campaignBuilder';
import Dropdown from '@/components/form/Dropdown.vue';
import FormField from '@/components/form/FormField.vue';
import FormSection from '@/components/form/FormSection.vue';
import SegmentedSwitch from '@/components/page/SegmentedSwitch.vue';
import TipLabel from '@/components/page/TipLabel.vue';
import { __, formatMoney, formatNumber } from '@/i18n';
import type { SendChannel } from '@/messaging';
import { sendChannelLabel } from '@/messaging';
import { composeSms, smsBody } from '@/sms';

/**
 * Step 4, Message (`stepMessage`): the channels as cards in the Tenant's Channel Order, each Member getting the first
 * that reaches them, with who each reaches and what it costs; then each chosen channel's text, one at a time. WhatsApp
 * is a Meta-approved Marketing template, its blanks filled from the Member, with what a Member without the detail sees;
 * the SMS and the push mirror its text until staff edit their own. The SMS has its `RM0 {brand}:` head locked and is
 * counted as sent; with a voucher, Members reached by SMS without the Mobile App get their own text with no voucher.
 * An Automation's counts and cost are a month of its trigger.
 */
const emit = defineEmits<{ tab: [channel: SendChannel] }>();
const { plan, page, reach, blanks, template, error, mirror, brand, audienceMissing, monthly } = inject(BUILDER_MESSAGE)!;

const offered = computed(() => page.channelOrder.filter((channel) => channel !== 'push' || page.push.available));

function toggle(channel: SendChannel): void {
    const on = !plan.channels.includes(channel);
    plan.channels = page.channelOrder.filter((one) => (one === channel ? on : plan.channels.includes(one)));
    tab.value = on ? channel : (plan.channels[0] ?? null);
    mirror();
}

const tab = ref<SendChannel | null>(plan.channels[0] ?? null);
watch(tab, (now) => now && emit('tab', now), { immediate: true });
watch(
    () => plan.channels.slice(),
    (channels) => {
        if (tab.value === null || !channels.includes(tab.value)) {
            tab.value = channels[0] ?? null;
        }
    },
);

function who(channel: SendChannel): string {
    if (audienceMissing.value !== null) {
        return audienceMissing.value;
    }

    if (reach.value === null) {
        return '…';
    }

    const chosen = formatNumber(reach.value.by[channel] ?? 0);
    const reachable = formatNumber(reach.value.reachable[channel] ?? 0);

    if (monthly) {
        return plan.channels.includes(channel)
            ? __('~:count / month', { count: chosen })
            : channel === 'push'
              ? __('~:count opted in / month', { count: reachable })
              : __('~:count reachable / month', { count: reachable });
    }

    return plan.channels.includes(channel)
        ? __('~:count members', { count: chosen })
        : channel === 'push'
          ? __('~:count opted in', { count: reachable })
          : __('~:count reachable', { count: reachable });
}

function price(channel: SendChannel): string {
    const rate = channel === 'push' ? 0 : page.rates[channel];

    if (channel === 'push') {
        return __('Free');
    }

    if (rate === null) {
        return __('Rate not set');
    }

    return channel === 'whatsapp' ? __(':price / delivered', { price: formatMoney(rate, 'MYR') }) : __(':price / sent', { price: formatMoney(rate, 'MYR') });
}

// ---- WhatsApp.

const templateOptions = computed(() =>
    page.templates.map((one) => ({
        value: one.id,
        label: one.sendable ? one.name : __(':name (:status)', { name: one.name, status: one.status === 'rejected' ? __('rejected') : __('waiting for Meta') }),
        sub: one.from === 'starter' ? __('Beely starter') : brand.value,
        group: one.sendable ? undefined : __('Not approved by Meta yet'),
        disabled: !one.sendable,
    })),
);

function pickTemplate(id: unknown): void {
    plan.whatsapp_template_id = id === '' || id === null ? null : Number(id);
    mirror();
}

const blankLabel = (key: string): string => page.blanks.find((blank) => blank.key === key)?.label ?? key;
const memberBlanks = computed(() => blanks.value.filter((key) => MEMBER_BLANKS.includes(key)));
/** The blanks no Member detail fills (an occasion, a notice): staff write what they say. */
const textBlanks = computed(() => blanks.value.filter((key) => !MEMBER_BLANKS.includes(key) && !key.startsWith('voucher_')));

function fill(key: string) {
    plan.fills[key] ??= defaultFill(key, brand.value);

    return plan.fills[key];
}

// ---- SMS.

const sms = computed(() => composeSms(plan.sms_body ?? '', page.composer));
const noApp = computed(() => composeSms(plan.no_app_body ?? '', page.composer));
const needsNoApp = computed(() => plan.voucher_id !== null && plan.channels.includes('sms'));
const head = computed(() => page.composer.head.trim());
const mirrors = computed(() => plan.channels.includes('whatsapp') && template.value !== null);

function smsIn(value: string): void {
    plan.sms_body = smsBody(value, page.composer.brand);
    plan.sms_own = mirrors.value;

    if (!plan.channels.includes('whatsapp')) {
        mirror();
    }
}

function blockedText(blocked: 'link' | 'phone' | null): string | null {
    return blocked === 'link'
        ? __('Take out the link. Malaysian networks block SMS with links.')
        : blocked === 'phone'
          ? __('Take out the phone number. Malaysian networks block SMS with phone numbers.')
          : null;
}

function resetSms(): void {
    plan.sms_own = false;
    mirror();
}

// ---- Push.

const pushSource = computed(() => (plan.channels.includes('whatsapp') && template.value ? __('WhatsApp message') : plan.channels.includes('sms') ? __('SMS') : null));

function pushIn(): void {
    plan.push_own = pushSource.value !== null;
}

function resetPush(): void {
    plan.push_own = false;
    mirror();
}

const costLine = computed(() =>
    reach.value && plan.channels.length
        ? __(':count members, excludes Discount Given', { count: formatNumber(reach.value.will) })
        : null,
);
</script>

<template>
    <FormSection :title="__('Channels')">
        <template #description>
            {{ __('Each member gets one message,') }}
            <TipLabel
                :tip="__('Members receive one message on the first selected channel that can reach them. Unreachable members fall back to the next selected channel in your Messaging Rules order.')"
                data-test="channel-order-tip"
                >{{ __('in this order') }}</TipLabel
            >{{ __(': :order.', { order: page.channelOrder.map(sendChannelLabel).join(', ') }) }}
            <a href="/messaging/rules" target="_blank" rel="noopener" class="block text-(--beely-blue)" data-test="change-order">{{ __('Change order') }}</a>
        </template>
        <template #default>
            <div class="chgrid" role="group" :aria-label="__('Channels')" data-test="channels">
                <button
                    v-for="channel in offered"
                    :key="channel"
                    type="button"
                    class="mchip mchip--card"
                    :class="{ on: plan.channels.includes(channel) }"
                    :aria-pressed="plan.channels.includes(channel)"
                    :data-test="`channel-${channel}`"
                    @click="toggle(channel)"
                >
                    <span class="mchip-top">
                        <span class="mchip-box" aria-hidden="true"><IconCheck v-if="plan.channels.includes(channel)" :size="11" :stroke-width="2.8" /></span>
                        <b>{{ sendChannelLabel(channel) }}</b>
                    </span>
                    <span class="mchip-sub tabular-nums">{{ who(channel) }}</span>
                    <span class="mchip-sub">{{ price(channel) }}</span>
                </button>
            </div>
            <p v-if="error('channels')" class="fld-err" role="alert">{{ error('channels') }}</p>
            <p v-if="!page.push.available" class="fld-hint">{{ __('Push Notification needs the Mobile App.') }}</p>
            <div v-if="reach && plan.channels.length" class="recon" data-test="message-cost">
                <div class="rc tot">
                    <span>{{ monthly ? __('Estimated Messaging Cost a Month') : __('Estimated Messaging Cost') }}<span class="block text-(length:--fs-xs) font-medium text-(--ink3)">{{ costLine }}</span></span>
                    <b class="tabular-nums">{{ formatMoney(reach.cost, 'MYR') }}</b>
                </div>
            </div>
        </template>
    </FormSection>

    <FormSection v-if="plan.channels.length" :title="__('Message')" :description="__('SMS and Push Notification mirror your WhatsApp template until edited.')">
        <SegmentedSwitch
            v-if="plan.channels.length > 1 && tab"
            v-model="tab"
            :options="plan.channels.map((channel) => ({ value: channel, label: sendChannelLabel(channel) }))"
            :aria-label="__('Channel')"
            class="self-start"
            data-test="message-tab"
        />

        <template v-if="tab === 'whatsapp'">
            <FormField :label="__('WhatsApp Template')" for="template" :error="error('whatsapp_template_id')">
                <Dropdown
                    id="template"
                    :model-value="plan.whatsapp_template_id ?? ''"
                    :options="templateOptions"
                    :placeholder="__('Choose an approved template')"
                    :aria-label="__('WhatsApp template')"
                    :invalid="!!error('whatsapp_template_id')"
                    searchable
                    class="w-full max-w-110"
                    test-id="template"
                    @update:model-value="pickTemplate"
                />
            </FormField>
            <p class="fld-hint">
                {{ __('Only Meta-approved templates can be sent.') }}
                <a href="/messaging/templates" target="_blank" rel="noopener" class="text-(--beely-blue)">{{ __('Manage templates') }}</a>
            </p>

            <div v-if="memberBlanks.length" class="fld">
                <span class="fld-l">{{ __('Personalisation Fallbacks') }}</span>
                <div class="wv" data-test="fallbacks">
                    <div class="wv-h"><span>{{ __('Field') }}</span><span>{{ __('Member Detail') }}</span><span>{{ __('Default Fallback') }}</span></div>
                    <div v-for="key in memberBlanks" :key="key" class="wv-r">
                        <span>{{ blankLabel(key) }}</span>
                        <span>{{ __('Member\'s :detail', { detail: blankLabel(key).toLowerCase() }) }}</span>
                        <span class="wv-in">
                            <input
                                v-model="fill(key).fallback"
                                class="inp"
                                maxlength="60"
                                :aria-label="__('Default fallback for :detail', { detail: blankLabel(key).toLowerCase() })"
                                :aria-invalid="!!error(`fills.${key}`) || undefined"
                                :data-test="`fallback-${key}`"
                            />
                            <span v-if="error(`fills.${key}`)" class="fld-err" role="alert">{{ error(`fills.${key}`) }}</span>
                        </span>
                    </div>
                </div>
            </div>
        </template>

        <template v-if="tab === 'sms'">
            <FormField :label="__('SMS Text')" :error="error('sms_body')">
                <div class="sms-box" :class="{ 'is-bad': !!error('sms_body') }">
                    <div class="sms-hd">
                        <span><IconLock :size="12" aria-hidden="true" /><span>{{ head }}</span></span><span class="sms-req">{{ __('Required prefix') }}</span>
                    </div>
                    <textarea :value="plan.sms_body ?? ''" class="inp" rows="4" :aria-label="__('SMS text')" data-test="sms-body" @input="smsIn(($event.target as HTMLTextAreaElement).value)" />
                    <div class="sms-ft">
                        <span v-if="mirrors" class="sms-sync" data-test="sms-follow">
                            <template v-if="plan.sms_own">{{ __('Customised separately.') }} <button type="button" class="lnk-btn" @click="resetSms">{{ __('Reset to match WhatsApp') }}</button></template>
                            <template v-else>{{ __('Mirrors WhatsApp; edit to customise') }}</template>
                        </span>
                        <span v-else class="sms-sync">{{ __('No links or phone numbers') }}</span>
                        <span class="sms-cnt tabular-nums" :class="{ over: sms.parts > 1 }" data-test="sms-count">
                            {{ __(':length chars (:parts SMS)', { length: sms.length, parts: sms.parts }) }}
                        </span>
                    </div>
                </div>
            </FormField>
            <p v-if="!error('sms_body') && blockedText(sms.blocked)" class="fld-err" role="alert">{{ blockedText(sms.blocked) }}</p>
            <p class="fld-hint">{{ __('Malaysian networks require :head and block links or phone numbers. Each :count characters bills as 1 SMS, up to :parts.', { head, count: page.composer.perPart, parts: page.composer.maxParts }) }}</p>

            <FormField
                v-if="needsNoApp"
                :label="reach ? __('SMS to Members Without the Mobile App (about :count)', { count: formatNumber(reach.smsNoApp) }) : __('SMS to Members Without the Mobile App')"
                :error="error('no_app_body')"
            >
                <div class="sms-box" :class="{ 'is-bad': !!error('no_app_body') }">
                    <div class="sms-hd">
                        <span><IconLock :size="12" aria-hidden="true" /><span>{{ head }}</span></span><span class="sms-req">{{ __('Required prefix') }}</span>
                    </div>
                    <textarea
                        :value="plan.no_app_body ?? ''"
                        class="inp"
                        rows="3"
                        :aria-label="__('SMS without the app')"
                        data-test="no-app-body"
                        @input="plan.no_app_body = smsBody(($event.target as HTMLTextAreaElement).value, page.composer.brand)"
                    />
                    <div class="sms-ft">
                        <span class="sms-sync">{{ __('No voucher wallet, so no voucher mention') }}</span>
                        <span class="sms-cnt tabular-nums" :class="{ over: noApp.parts > 1 }">{{ __(':length chars (:parts SMS)', { length: noApp.length, parts: noApp.parts }) }}</span>
                    </div>
                </div>
            </FormField>
        </template>

        <template v-if="tab === 'push'">
            <FormField :label="__('Title')" for="push-title" :error="error('push_title')">
                <input id="push-title" v-model="plan.push_title" class="inp w-full max-w-110" :maxlength="page.push.titleLimit" data-test="push-title" @input="pushIn" />
            </FormField>
            <FormField :label="__('Text')" for="push-body" :error="error('push_body')">
                <input id="push-body" v-model="plan.push_body" class="inp w-full max-w-110" :maxlength="page.push.bodyLimit" data-test="push-body" @input="pushIn" />
            </FormField>
            <p v-if="pushSource" class="fld-hint" data-test="push-follow">
                <template v-if="plan.push_own">{{ __('Customised separately.') }} <button type="button" class="lnk-btn" @click="resetPush">{{ __('Reset to match :source', { source: pushSource }) }}</button></template>
                <template v-else>{{ __('Mirrors the :source; edit to customise.', { source: pushSource }) }}</template>
            </p>
            <p class="fld-hint">{{ __('Sent to Mobile App members who opted in to promotional notifications.') }}</p>
        </template>

        <div v-if="textBlanks.length" class="fld">
            <span class="fld-l">{{ __('What the message says') }}</span>
            <FormField v-for="key in textBlanks" :key="key" :label="blankLabel(key)" :for="`fill-${key}`" :error="error(`fills.${key}`)">
                <input :id="`fill-${key}`" v-model="fill(key).text" class="inp w-full max-w-110" maxlength="60" :data-test="`fill-${key}`" />
            </FormField>
        </div>

        <p v-if="tab === 'whatsapp' && template && !template.sendable" class="form-note form-note--warn"><IconAlertTriangle aria-hidden="true" />{{ __('Meta has not approved this template yet.') }}</p>
    </FormSection>
</template>
