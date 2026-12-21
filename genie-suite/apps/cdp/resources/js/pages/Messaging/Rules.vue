<script setup lang="ts">
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@genie/ui/components/dialog';
import { router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AffixInput from '@/components/form/AffixInput.vue';
import FormField from '@/components/form/FormField.vue';
import TimeField from '@/components/form/TimeField.vue';
import MessagingSetupTabs from '@/components/messaging/MessagingSetupTabs.vue';
import SettingRow from '@/components/settings/SettingRow.vue';
import ViewSection from '@/components/settings/ViewSection.vue';
import { __ } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import { capText, channelOrderText, clockText } from '@/messaging';
import type { ChannelOrderPreset, SendChannel } from '@/messaging';
import { undoToast } from '@/toasts';
import type { MessagingRules } from '@/types/cdp';

/**
 * Messaging Rules, Messaging Setup's second tab (CDP prototype v1.1 `messaging-settings.html`, K4): the rules read as
 * they are, with nothing that looks tappable but is not. Limits has its scope line and an Edit on its heading, which
 * opens a small dialog (the weekly limit and the quiet hours). The prototype's builder links Change Order here, but the
 * page has no place for it: Channel Order is a section of its own, as Limits is (ADR-046). Each save toasts with an Undo
 * that saves the rules as they were (W12). Opt-outs is read only, its Notifications Off in the App only for a Tenant
 * with the Mobile App (v1.1 drops it with the app's push).
 */
const props = defineProps<{
    rules: MessagingRules;
    maxCapMessages: number;
    orders: Record<ChannelOrderPreset, SendChannel[]>;
    mobileApp: boolean;
}>();

const preset = computed<ChannelOrderPreset>(() => (props.rules.channel_order.join() === props.orders.cost.join() ? 'cost' : 'reach'));

/** Each dialog sends every rule, as the page shows them, with its own changed. */
const form = useForm({ quiet_from: '', quiet_until: '', cap_messages: '', channel_order: 'reach' as ChannelOrderPreset });
const editing = ref<'limits' | 'order' | null>(null);

/** The rules as the page shows them, as the form sends them. */
function current(): { quiet_from: string; quiet_until: string; cap_messages: string; channel_order: ChannelOrderPreset } {
    return { quiet_from: props.rules.quiet_from, quiet_until: props.rules.quiet_until, cap_messages: String(props.rules.cap_messages), channel_order: preset.value };
}

function edit(which: 'limits' | 'order'): void {
    form.defaults(current());
    form.reset();
    form.clearErrors();
    editing.value = which;
}

function save(): void {
    // Undo puts back exactly what was there, an older cap's own number of days too (a save makes it weekly).
    const was = { ...current(), cap_days: props.rules.cap_days };

    form.put('/messaging/rules', {
        preserveScroll: true,
        onSuccess: () => {
            editing.value = null;
            undoToast(__('Messaging rules saved; they apply from the next send.'), () => router.put('/messaging/rules', was, { preserveScroll: true }));
        },
    });
}

const ORDER_LINES = computed<Record<ChannelOrderPreset, { title: string; line: string }>>(() => ({
    reach: { title: __('Reach First'), line: __('WhatsApp, then SMS, then push. Most Members read it on WhatsApp.') },
    cost: { title: __('Cost First'), line: __('Push, then WhatsApp, then SMS. Free push goes first to Members with the app.') },
}));
</script>

<template>
    <CdpLayout :title="__('Messaging Setup')">
        <MessagingSetupTabs />

        <div class="vstack">
            <ViewSection :title="__('Limits')" :scope="__('Applied to every campaign and automation.')" data-test="limits">
                <template #action>
                    <button type="button" class="page-btn page-btn--sec page-btn--sm" :aria-label="__('Edit Limits')" data-test="edit-limits" @click="edit('limits')">{{ __('Edit') }}</button>
                </template>
                <SettingRow :label="__('Weekly Limit')" :desc="__('Marketing messages per member. Order updates still go through.')">
                    <span data-test="weekly-limit">{{ capText(rules.cap_messages, rules.cap_days) }}</span>
                </SettingRow>
                <SettingRow :label="__('Quiet Hours')" :desc="__('A send in quiet hours waits until they end.')">
                    <span data-test="quiet-hours">{{ __(':from to :until', { from: clockText(rules.quiet_from), until: clockText(rules.quiet_until) }) }}</span>
                </SettingRow>
            </ViewSection>

            <ViewSection :title="__('Channel Order')" :scope="__('Each member gets one message, on the first of a campaign\'s channels that reaches them.')" data-test="channel-order">
                <template #action>
                    <button type="button" class="page-btn page-btn--sec page-btn--sm" :aria-label="__('Edit Channel Order')" data-test="edit-order" @click="edit('order')">{{ __('Edit') }}</button>
                </template>
                <SettingRow :label="ORDER_LINES[preset].title" :desc="__('A member a channel cannot reach is tried on the next.')">
                    <span data-test="order">{{ channelOrderText(rules.channel_order) }}</span>
                </SettingRow>
            </ViewSection>

            <ViewSection :title="__('Opt-outs')" :scope="__('Members opt out themselves, and every campaign and automation follows.')" data-test="opt-outs">
                <SettingRow :label="__('Stop Promotions on WhatsApp')" :desc="__('A member taps Stop promotions on a marketing message.')" :value="__('No marketing on any channel')" />
                <SettingRow :label="__('Opt-out Link in SMS')" :desc="__('A member opens the link at the end of a marketing SMS.')" :value="__('No marketing on any channel')" />
                <SettingRow v-if="mobileApp" :label="__('Notifications Off in the App')" :desc="__('A member turns off promotional notifications on their phone or in the Mobile App.')" :value="__('No push; other channels unchanged')" />
                <SettingRow :label="__('Opted-out Members')" :desc="__('Left out of every campaign. Counted under No marketing consent in Who Gets It.')" :value="__('Excluded automatically')" />
            </ViewSection>
        </div>

        <Dialog :open="editing !== null" @update:open="(open: boolean) => !open && (editing = null)">
            <DialogContent class="sm:max-w-[440px]">
                <form class="grid gap-4" :data-test="`${editing}-form`" @submit.prevent="save">
                    <DialogHeader>
                        <DialogTitle>{{ editing === 'order' ? __('Edit Channel Order') : __('Edit Limits') }}</DialogTitle>
                        <DialogDescription v-if="editing === 'limits' && rules.cap_days !== 7">
                            {{ __('Now :limit. Saving makes it a weekly limit.', { limit: capText(rules.cap_messages, rules.cap_days).toLowerCase() }) }}
                        </DialogDescription>
                        <DialogDescription v-else class="sr-only">{{ __('Applied to every campaign and automation.') }}</DialogDescription>
                    </DialogHeader>

                    <template v-if="editing === 'limits'">
                        <FormField for="cap-messages" :label="__('Marketing Messages per Member')" :error="form.errors.cap_messages" :hint="__('A member over the limit is skipped for that send.')">
                            <AffixInput id="cap-messages" v-model="form.cap_messages" :suffix="__('a week')" min="1" :max="maxCapMessages" step="1" class="w-40" :invalid="!!form.errors.cap_messages" data-test="cap-messages" />
                        </FormField>
                        <fieldset class="m-0 min-w-0 border-0 p-0">
                            <legend class="fld-l mb-2">{{ __('Quiet Hours') }}</legend>
                            <div class="flex flex-wrap gap-4">
                                <FormField for="quiet-from" :label="__('From')" :error="form.errors.quiet_from">
                                    <TimeField id="quiet-from" v-model="form.quiet_from" :step="60" :label="__('From')" :invalid="!!form.errors.quiet_from" test-id="quiet-from" />
                                </FormField>
                                <FormField for="quiet-until" :label="__('Until')" :error="form.errors.quiet_until">
                                    <TimeField id="quiet-until" v-model="form.quiet_until" :step="60" :label="__('Until')" :invalid="!!form.errors.quiet_until" test-id="quiet-until" />
                                </FormField>
                            </div>
                        </fieldset>
                    </template>

                    <div v-else class="ogrid" role="radiogroup" :aria-label="__('Channel Order')">
                        <label v-for="(text, key) in ORDER_LINES" :key="key" class="ochip" :class="{ on: form.channel_order === key }" :data-test="`order-${key}`">
                            <input v-model="form.channel_order" type="radio" name="order" :value="key" class="sr-only" />
                            <span class="ochip-top"><b>{{ text.title }}</b><i class="ochip-rad" aria-hidden="true" /></span>
                            <span>{{ text.line }}</span>
                        </label>
                    </div>

                    <div class="flex justify-end gap-2">
                        <button type="button" class="page-btn page-btn--sec" @click="editing = null">{{ __('Cancel') }}</button>
                        <button type="submit" class="page-btn" :disabled="form.processing" data-test="save-rules">{{ __('Save') }}</button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    </CdpLayout>
</template>
