<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { IconAlertCircle, IconClock, IconInfoCircle, IconLock } from '@tabler/icons-vue';
import { computed, inject, ref, watch } from 'vue';
import { AUTOMATION_BUILDER, customTiming, inDays, isDated, lowerFirst, SEND_TIMES, timingLabel, timingPresets } from '@/automationBuilder';
import { automationTimingText, triggerDescription, triggerLabel, triggerOnceText } from '@/campaigns';
import EditNotice from '@/components/automations/builder/EditNotice.vue';
import Dropdown from '@/components/form/Dropdown.vue';
import FormField from '@/components/form/FormField.vue';
import FormSection from '@/components/form/FormSection.vue';
import PresetNumber from '@/components/form/PresetNumber.vue';
import SegmentedSwitch from '@/components/page/SegmentedSwitch.vue';
import { __ } from '@/i18n';
import { shortClockText } from '@/messaging';
import type { AutomationTrigger } from '@/types/cdp';

/**
 * Step 1 of an Automation, Trigger (`stepTrigger`): a new one picks one of the triggers with no Automation yet, as
 * option cards, which fills in its timing, template, channels and name; Edit shows its trigger locked. Then its name;
 * When It Sends, the trigger's presets or a Custom number of days (or %); Send At, for a timing in days, the
 * trigger's own time (or when quiet hours end, for a day with no time of its own) or A Set Time; and its fixed once
 * per Member rule.
 */
const { plan, page, error, nameEdited, startTrigger } = inject(AUTOMATION_BUILDER)!;

/** Choose what starts it, until one is picked: picking one answers it at once, before the next check comes back. */
const triggerError = computed(() => (plan.trigger ? undefined : error('trigger')));

const presets = computed(() => (plan.trigger ? timingPresets(plan.trigger) : []));
const custom = computed(() => (plan.trigger ? customTiming(plan.trigger) : null));

/**
 * When It Sends as the preset control has it: a preset's key ("days_after:3"), or Custom's number as typed, kept as
 * typed while Custom is picked, even where it matches a preset. A number that is not a whole one in range is sent as
 * none, which the server says is out of range.
 */
const presetKey = (timing: string, value: number | null): string => `${timing}:${value ?? ''}`;
const isPreset = (key: string): boolean => presets.value.some((preset) => presetKey(preset.choice.timing, preset.choice.value) === key);

const typed = ref<string | null>(plan.timing !== null && !isPreset(presetKey(plan.timing, plan.timing_value)) ? String(plan.timing_value ?? '') : null);

watch(
    () => plan.trigger,
    () => (typed.value = null),
);

const timingModel = computed<string>({
    get: () => typed.value ?? (plan.timing === null ? '' : presetKey(plan.timing, plan.timing_value)),
    set: (value) => {
        const preset = presets.value.find((one) => presetKey(one.choice.timing, one.choice.value) === value);
        typed.value = preset ? null : value;

        if (preset) {
            plan.timing = preset.choice.timing;
            plan.timing_value = preset.choice.value;
        } else if (custom.value) {
            const number = Number(value);
            plan.timing = custom.value.timing;
            plan.timing_value = value.trim() !== '' && Number.isInteger(number) && number >= 0 && number <= 1000 ? number : null;
        }

        if (!inDays(plan.timing)) {
            plan.send_set = false;
            plan.send_at = null;
        }
    },
});

const presetLabels = computed(() => Object.fromEntries(presets.value.map((preset) => [presetKey(preset.choice.timing, preset.choice.value), preset.label])));
const timingError = computed(() => error('timing') ?? error('timing_value'));
const sentence = computed(() => (plan.trigger && plan.timing && (plan.timing_value !== null || !custom.value || plan.timing !== custom.value.timing) ? automationTimingText(plan.trigger, plan.timing, plan.timing_value) : null));

// ---- Send At.

const dated = computed(() => isDated(plan.trigger));
const sendModes = computed(() => [
    { value: 'trigger', label: dated.value ? __('When Quiet Hours End') : __('Same Time as the Trigger') },
    { value: 'set', label: __('A Set Time') },
]);
const sendMode = computed<string>({
    get: () => (plan.send_set ? 'set' : 'trigger'),
    set: (mode) => {
        plan.send_set = mode === 'set';

        if (!plan.send_set) {
            plan.send_at = null;
        }
    },
});
const sendTimes = SEND_TIMES.map((time) => ({ value: time, label: shortClockText(time) }));
const sendHint = computed(() =>
    plan.send_set
        ? __('Sent at the same time for every member.')
        : dated.value
          ? __('Sends at :time on the trigger date.', { time: shortClockText(page.rules.quietUntil) })
          : __('Sends at the trigger time, or :time if during quiet hours.', { time: shortClockText(page.rules.quietUntil) }),
);

function pick(trigger: AutomationTrigger): void {
    if (plan.trigger !== trigger) {
        startTrigger(trigger);
    }
}

function rename(value: string): void {
    plan.name = value;
    nameEdited.value = true;
}
</script>

<template>
    <EditNotice />

    <FormSection v-if="page.editing" :title="__('Trigger')" :description="plan.trigger ? triggerDescription(plan.trigger) : undefined">
        <span class="lockv" data-test="trigger-locked"><IconLock :size="14" aria-hidden="true" /><span>{{ plan.trigger ? triggerLabel(plan.trigger) : '' }}</span></span>
        <p v-if="error('trigger')" class="fld-err" role="alert"><IconAlertCircle aria-hidden="true" />{{ error('trigger') }}</p>
    </FormSection>

    <FormSection v-else :title="__('Trigger')">
        <template v-if="page.triggers.length">
            <div class="ogrid tgrid" :class="{ 'sel-bad': !!triggerError }" role="radiogroup" :aria-label="__('Trigger')" data-test="triggers">
                <label v-for="trigger in page.triggers" :key="trigger" class="ochip" :class="{ on: plan.trigger === trigger }" :data-test="`trigger-${trigger}`">
                    <input type="radio" name="trigger" :value="trigger" :checked="plan.trigger === trigger" class="sr-only" @change="pick(trigger)" />
                    <span class="ochip-top"><b>{{ triggerLabel(trigger) }}</b><i class="ochip-rad" aria-hidden="true" /></span>
                    <span>{{ triggerDescription(trigger) }}</span>
                </label>
            </div>
            <p v-if="triggerError" class="fld-err" role="alert"><IconAlertCircle aria-hidden="true" />{{ triggerError }}</p>
            <p class="fld-hint">{{ __('One automation per trigger prevents duplicate messages to the same member.') }}</p>
        </template>
        <p v-else class="form-note m-0" data-test="no-free-trigger">
            <IconInfoCircle aria-hidden="true" />
            <span>{{ __('Every trigger has an automation.') }} <Link href="/automations">{{ __('All Automations') }}</Link></span>
        </p>
    </FormSection>

    <template v-if="plan.trigger">
        <FormSection :title="__('Automation Name')">
            <FormField :label="__('Automation Name')" for="name" bare :error="error('name')">
                <input
                    id="name"
                    :value="plan.name"
                    class="inp w-full max-w-110"
                    maxlength="120"
                    :aria-label="__('Automation name')"
                    :aria-invalid="!!error('name') || undefined"
                    data-test="name"
                    @input="rename(($event.target as HTMLInputElement).value)"
                />
            </FormField>
        </FormSection>

        <FormSection :title="__('When It Sends')" :description="__('Timed from when the trigger happens. Nothing goes out between :from and :until.', { from: shortClockText(page.rules.quietFrom), until: shortClockText(page.rules.quietUntil) })">
            <div v-if="custom" class="fld" data-test="timing">
                <PresetNumber
                    :key="plan.trigger"
                    v-model="timingModel"
                    :presets="presets.map((preset) => presetKey(preset.choice.timing, preset.choice.value))"
                    :preset-label="(key) => presetLabels[key] ?? key"
                    :custom-default="String(custom.start)"
                    :unit="custom.unit"
                    :prefix="custom.prefix"
                    :min="String(custom.range[0])"
                    :max="String(custom.range[1])"
                    :unlimited="false"
                    :label="__('When it sends')"
                    :invalid="!!timingError"
                    test-id="timing"
                />
                <p v-if="timingError" class="fld-err" role="alert"><IconAlertCircle aria-hidden="true" />{{ timingError }}</p>
                <p v-else-if="sentence" class="fld-hint" data-test="timing-sentence">{{ __('Sends :timing.', { timing: lowerFirst(sentence) }) }}</p>
            </div>
            <p v-else class="tval" data-test="timing">{{ __(':timing.', { timing: timingLabel(plan) ?? __('Right away') }) }}</p>
        </FormSection>

        <FormSection v-if="inDays(plan.timing)" :title="__('Send At')">
            <div class="sendat">
                <SegmentedSwitch v-model="sendMode" :options="sendModes" :aria-label="__('Send at')" class="w-fit" data-test="send-mode" />
                <Dropdown
                    v-if="plan.send_set"
                    id="send-at"
                    :model-value="plan.send_at ?? ''"
                    :options="sendTimes"
                    :placeholder="__('Choose a time')"
                    :aria-label="__('Send time')"
                    :invalid="!!error('send_at')"
                    :icon="IconClock"
                    class="w-44!"
                    test-id="send-at"
                    @update:model-value="(value) => (plan.send_at = value === '' ? null : String(value))"
                />
            </div>
            <p v-if="plan.send_set && error('send_at')" class="fld-err" role="alert"><IconAlertCircle aria-hidden="true" />{{ error('send_at') }}</p>
            <p class="fld-hint" data-test="send-hint">{{ sendHint }}</p>
        </FormSection>

        <FormSection :title="__('Once per Member')" :description="__('Prevents duplicate sends to the same member.')">
            <span class="lockv" data-test="once"><IconLock :size="14" aria-hidden="true" /><span>{{ triggerOnceText(plan.trigger) }}</span></span>
        </FormSection>
    </template>
</template>
