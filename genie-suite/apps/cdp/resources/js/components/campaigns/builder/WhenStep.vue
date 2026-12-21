<script setup lang="ts">
import { IconAlertTriangle, IconInfoCircle } from '@tabler/icons-vue';
import { computed, inject } from 'vue';
import { addDays, BUILDER, inQuietHours, malaysianTime } from '@/campaignBuilder';
import type { When } from '@/campaignBuilder';
import DateField from '@/components/form/DateField.vue';
import Dropdown from '@/components/form/Dropdown.vue';
import FormField from '@/components/form/FormField.vue';
import FormSection from '@/components/form/FormSection.vue';
import TimeField from '@/components/form/TimeField.vue';
import { __ } from '@/i18n';
import { capText, clockText, shortClockText } from '@/messaging';

/**
 * Step 5, When (`stepWhen`): Send Now, Send Later once, or Repeat weekly or monthly up to 3 months. Nothing goes out in
 * the quiet hours: a send that falls in them waits until they end, which is said beside it, never refused.
 */
const { plan, page, error } = inject(BUILDER)!;

// Edit (K6c) changes a send still to go, so it has no Send Now.
const CHOICES = computed<{ value: When; label: string; hint: string }[]>(() => [
    ...(page.editing ? [] : [{ value: 'now' as When, label: __('Send Now'), hint: __('Goes out as soon as you launch it.') }]),
    { value: 'later', label: __('Send Later'), hint: __('Once, on a date and time you pick.') },
    { value: 'repeat', label: __('Repeat'), hint: __('Weekly or monthly, on a schedule.') },
]);

function pick(when: When): void {
    plan.when = when;

    if (when !== 'now') {
        plan.send_on ??= page.today;
        plan.send_time ??= '10:00';
    }

    if (when === 'repeat') {
        plan.repeat ??= 'weekly';
        plan.ends_on ??= addDays(plan.send_on ?? page.today, 28);
    }
}

const quiet = computed(() => ({ from: shortClockText(page.rules.quietFrom), until: shortClockText(page.rules.quietUntil) }));
const quietNow = computed(() => plan.when === 'now' && inQuietHours(malaysianTime(), page.rules.quietFrom, page.rules.quietUntil));
const quietThen = computed(() => plan.when !== 'now' && plan.send_time !== null && inQuietHours(plan.send_time, page.rules.quietFrom, page.rules.quietUntil));
const repeatOptions = [
    { value: 'weekly', label: __('Weekly') },
    { value: 'monthly', label: __('Monthly') },
];
</script>

<template>
    <FormSection :title="__('When It Goes Out')">
        <div class="ogrid" role="radiogroup" :aria-label="__('When it goes out')" data-test="when">
            <label v-for="choice in CHOICES" :key="choice.value" class="ochip" :class="{ on: plan.when === choice.value }" :data-test="`when-${choice.value}`">
                <input type="radio" name="when" :value="choice.value" :checked="plan.when === choice.value" class="sr-only" @change="pick(choice.value)" />
                <span class="ochip-top"><b>{{ choice.label }}</b><i class="ochip-rad" aria-hidden="true" /></span>
                <span>{{ choice.hint }}</span>
            </label>
        </div>
        <p v-if="error('when')" class="fld-err" role="alert">{{ error('when') }}</p>
        <p v-if="quietNow" class="form-note form-note--warn" data-test="quiet-now">
            <IconAlertTriangle aria-hidden="true" />{{ __('It is quiet hours now. It will go out at :until.', { until: quiet.until }) }}
        </p>
    </FormSection>

    <FormSection
        v-if="plan.when === 'later' || plan.when === 'repeat'"
        :title="plan.when === 'later' ? __('Send Time') : __('First Send')"
        :description="__('Nothing goes out between :from and :until.', quiet)"
    >
        <div class="wrow">
            <FormField :label="__('Date')" for="send-on" :error="error('send_on')">
                <DateField id="send-on" :label="__('Date')" v-model="plan.send_on" :min="page.today" data-test="send-on" />
            </FormField>
            <FormField :label="__('Time')" for="send-time" :error="error('send_time')">
                <TimeField id="send-time" v-model="plan.send_time" :step="15" :label="__('Time')" :invalid="!!error('send_time')" test-id="send-time" />
            </FormField>
            <FormField v-if="plan.when === 'repeat'" :label="__('Repeat')" for="repeat" :error="error('repeat')">
                <Dropdown
                    id="repeat"
                    :model-value="plan.repeat ?? ''"
                    :options="repeatOptions"
                    :aria-label="__('Repeat')"
                    class="w-40!"
                    test-id="repeat"
                    @update:model-value="(value) => (plan.repeat = value as 'weekly' | 'monthly')"
                />
            </FormField>
        </div>
        <p v-if="quietThen" class="form-note form-note--warn" data-test="quiet-then">
            <IconAlertTriangle aria-hidden="true" />{{ __(':time is in quiet hours. It will go out at :until.', { time: clockText(plan.send_time!), until: quiet.until }) }}
        </p>
    </FormSection>

    <FormSection v-if="plan.when === 'repeat'" :title="__('Ends')" :description="__('Up to 3 months. To run it longer, duplicate it when it ends.')">
        <FormField :label="__('Ends')" for="ends-on" bare :error="error('ends_on')">
            <DateField id="ends-on" :label="__('Ends')" v-model="plan.ends_on" :min="plan.send_on ?? page.today" :max="addDays(plan.send_on ?? page.today, 92)" data-test="ends-on" />
        </FormField>
    </FormSection>

    <FormSection :title="__('Message Limits')">
        <p class="form-note mb-0!">
            <IconInfoCircle aria-hidden="true" />
            <span>
                {{ __(':cap per member, on every channel.', { cap: capText(page.rules.capMessages, page.rules.capDays) }) }}
                <a href="/messaging/rules" target="_blank" rel="noopener" class="text-(--beely-blue)">{{ __('Messaging Rules') }}</a>
            </span>
        </p>
    </FormSection>
</template>
