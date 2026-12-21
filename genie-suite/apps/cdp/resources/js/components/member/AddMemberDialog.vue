<script setup lang="ts">
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@genie/ui/components/dialog';
import { Link, useForm, useHttp } from '@inertiajs/vue3';
import { IconAlertCircle } from '@tabler/icons-vue';
import { computed, nextTick, ref, watch } from 'vue';
import DateField from '@/components/form/DateField.vue';
import FormField from '@/components/form/FormField.vue';
import { __ } from '@/i18n';
import { channelLabel, formatPhone } from '@/members';
import type { Channel } from '@/types/cdp';

/**
 * Add Member (CDP hi-fi v1.0 `members.html` `addMember()`, HITL 61): the mobile, then the optional name, email and
 * birthday, a tick box for each channel the customer agreed to (none ticked: staff speak for them), then Send OTP and
 * Add. The customer reads the code from their SMS out to staff, who type it in and Confirm and Add. A number already
 * on file says whose it is and links to their record, as the prototype's does.
 */
type Outcome = { existing?: { id: string; name: string }; challenge?: string; phone?: string; minutes?: number };

const open = defineModel<boolean>('open', { required: true });

const CHANNELS: Channel[] = ['sms', 'email', 'whatsapp'];

const step = ref<'details' | 'code'>('details');
const existing = ref<{ id: string; name: string } | null>(null);
const minutes = ref(5);
const sentTo = ref('');
/** Step 1, answered in JSON (AddMemberController::start); step 2 is a visit, back to All Members with its status. */
const details = useHttp<{ phone: string; name: string; email: string; birthday: string; consent: Channel[] }, Outcome>('post', '/members/add/code', {
    phone: '',
    name: '',
    email: '',
    birthday: '',
    consent: [],
});
const form = useForm({ challenge: '', code: '' });
const codeInput = ref<HTMLInputElement | null>(null);

/** Errors that aren't the code's while on the code step: from Resend code, or a detail refused on confirming. */
const stepTwoErrors = computed(() => {
    const others = Object.entries(form.errors as Record<string, string>).filter(([field]) => field !== 'code' && field !== 'challenge');

    return [...new Set([...Object.values(details.errors as Record<string, string>), ...others.map(([, error]) => error)])];
});
const today = new Date().toISOString().slice(0, 10);

watch(open, (opened) => {
    if (opened) {
        step.value = 'details';
        existing.value = null;
        details.resetAndClearErrors();
        form.resetAndClearErrors();
    }
});

function toggle(channel: Channel): void {
    details.consent = details.consent.includes(channel) ? details.consent.filter((one) => one !== channel) : [...details.consent, channel];
}

/** Sends the code, or finds the Member who has the number. Sending again (Resend code) replaces the code before. */
async function send(): Promise<void> {
    existing.value = null;
    form.clearErrors();

    const outcome = await details.submit().catch(() => null);

    if (outcome?.existing) {
        existing.value = outcome.existing;
    } else if (outcome?.challenge) {
        form.challenge = outcome.challenge;
        form.code = '';
        minutes.value = outcome.minutes ?? 5;
        sentTo.value = formatPhone(outcome.phone ?? details.phone);
        step.value = 'code';
        void nextTick(() => codeInput.value?.focus());
    }
}

function confirm(): void {
    form.transform((data) => ({ ...details.data(), ...data })).post('/members/add', {
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
        },
    });
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-lg">
            <form v-if="step === 'details'" class="grid gap-4" data-test="add-member-form" @submit.prevent="send">
                <DialogHeader>
                    <DialogTitle>{{ __('Add Member') }}</DialogTitle>
                    <DialogDescription>{{ __('For a customer who wants to join here. An SMS code confirms the number is theirs.') }}</DialogDescription>
                </DialogHeader>

                <div class="fld-pair">
                    <FormField :label="__('Mobile')" for="add-phone" :error="details.errors.phone">
                        <input
                            id="add-phone"
                            v-model="details.phone"
                            class="inp tabular-nums"
                            inputmode="tel"
                            autocomplete="off"
                            required
                            :placeholder="__('012-345 6789')"
                            :aria-invalid="!!details.errors.phone || undefined"
                            data-test="add-member-phone"
                        />
                    </FormField>
                    <FormField :label="__('Name')" for="add-name" optional :error="details.errors.name">
                        <input id="add-name" v-model="details.name" class="inp" maxlength="100" autocomplete="off" :aria-invalid="!!details.errors.name || undefined" data-test="add-member-name" />
                    </FormField>
                    <FormField :label="__('Email')" for="add-email" optional :error="details.errors.email">
                        <input
                            id="add-email"
                            v-model="details.email"
                            class="inp"
                            type="email"
                            maxlength="255"
                            autocomplete="off"
                            :placeholder="__('name@example.com')"
                            :aria-invalid="!!details.errors.email || undefined"
                            data-test="add-member-email"
                        />
                    </FormField>
                    <FormField :label="__('Birthday')" for="add-birthday" optional :error="details.errors.birthday">
                        <DateField id="add-birthday" :label="__('Birthday')" v-model="details.birthday" min="1900-01-01" :max="today" :aria-invalid="!!details.errors.birthday || undefined" data-test="add-member-birthday" />
                    </FormField>
                </div>

                <FormField :label="__('The member agreed to receive marketing by')" :error="details.errors.consent">
                    <div class="chks" role="group" :aria-label="__('The member agreed to receive marketing by')">
                        <label v-for="channel in CHANNELS" :key="channel" class="chk">
                            <input type="checkbox" :checked="details.consent.includes(channel)" :data-test="`add-member-consent-${channel}`" @change="toggle(channel)" />{{ channelLabel(channel) }}
                        </label>
                    </div>
                </FormField>

                <p v-if="existing" class="form-note form-note--bad" role="alert" data-test="add-member-existing">
                    <IconAlertCircle aria-hidden="true" />
                    <span>
                        {{ __('This number already belongs to :name.', { name: existing.name }) }}
                        <Link :href="`/members/${existing.id}`">{{ __('Open their record') }}</Link> {{ __('instead.') }}
                    </span>
                </p>

                <p class="text-(length:--fs-sm) text-(--ink3)">{{ __('Marketing consent is never assumed; leave a channel unticked unless they said yes to it.') }}</p>

                <div class="flex justify-end gap-2">
                    <button type="button" class="page-btn page-btn--sec" @click="open = false">{{ __('Cancel') }}</button>
                    <button type="submit" class="page-btn" :disabled="details.processing" data-test="add-member-send">{{ __('Send OTP and Add') }}</button>
                </div>
            </form>

            <form v-else class="grid gap-4" data-test="add-member-code-form" @submit.prevent="confirm">
                <DialogHeader>
                    <DialogTitle>{{ __('Confirm the Number') }}</DialogTitle>
                    <DialogDescription>{{ __('A 6-digit code was sent by SMS to :phone. Ask the member to read it out.', { phone: sentTo }) }}</DialogDescription>
                </DialogHeader>

                <FormField :label="__('Code')" for="add-code" :error="form.errors.code">
                    <input
                        id="add-code"
                        ref="codeInput"
                        v-model="form.code"
                        class="inp inp--code tabular-nums"
                        inputmode="numeric"
                        autocomplete="one-time-code"
                        maxlength="6"
                        pattern="[0-9]{6}"
                        required
                        placeholder="000000"
                        :aria-invalid="!!form.errors.code || undefined"
                        data-test="add-member-code"
                    />
                </FormField>

                <p class="text-(length:--fs-sm) text-(--ink3)">
                    {{ __('The code works for :minutes minutes.', { minutes }) }}
                    <button type="button" class="lnk-btn" :disabled="details.processing" data-test="add-member-resend" @click="send">{{ __('Resend code') }}</button>
                </p>

                <!-- A resend refused (too many codes), or a detail refused on confirming: said here, with Back to fix it. -->
                <p v-for="error in stepTwoErrors" :key="error" class="form-note form-note--bad" role="alert"><IconAlertCircle aria-hidden="true" />{{ error }}</p>

                <div class="flex justify-end gap-2">
                    <button type="button" class="page-btn page-btn--sec" @click="step = 'details'">{{ __('Back') }}</button>
                    <button type="submit" class="page-btn" :disabled="form.processing" data-test="add-member-confirm">{{ __('Confirm and Add') }}</button>
                </div>
            </form>
        </DialogContent>
    </Dialog>
</template>
