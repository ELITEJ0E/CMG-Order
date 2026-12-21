<script setup lang="ts">
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@genie/ui/components/dialog';
import { useForm, useHttp } from '@inertiajs/vue3';
import { IconAlertCircle } from '@tabler/icons-vue';
import { computed, nextTick, ref, watch } from 'vue';
import FormField from '@/components/form/FormField.vue';
import { __ } from '@/i18n';
import { formatPhone } from '@/members';

/**
 * Replace Mobile Number (CDP v1.1 `member.html` `replace`, gaps W6 MB-20): the new number, the rules that hold, then
 * Send OTP. The code goes to the new number; the Member reads it out to staff, who type it in and Confirm. The number
 * changes only then, and a number another Member holds is refused: this never combines two accounts.
 */
const props = defineProps<{
    memberId: string;
    /** The number on the account now, as shown. */
    phone: string;
    /** With the Mobile App, vouchers stay with the account too. */
    vouchers: boolean;
}>();

const open = defineModel<boolean>('open', { required: true });

const step = ref<'number' | 'code'>('number');
const minutes = ref(5);
const sentTo = ref('');
/** Step 1, answered in JSON (ReplacePhoneController::start); step 2 is a visit, back to the Member with its status. */
const number = useHttp<{ phone: string }, { challenge: string; phone: string; minutes: number }>('post', `/members/${props.memberId}/phone/code`, { phone: '' });
const form = useForm({ challenge: '', code: '' });
const codeInput = ref<HTMLInputElement | null>(null);
/** The new number refused on confirming (it is the account's own now, or not a mobile number). */
const numberRefused = computed(() => (form.errors as Record<string, string>).phone ?? null);

watch(open, (opened) => {
    if (opened) {
        step.value = 'number';
        number.resetAndClearErrors();
        form.resetAndClearErrors();
    }
});

/** Sends the code to the new number. Sending again (Resend code) replaces the code before. */
async function send(): Promise<void> {
    form.clearErrors();

    const outcome = await number.submit().catch(() => null);

    if (outcome?.challenge) {
        form.challenge = outcome.challenge;
        form.code = '';
        minutes.value = outcome.minutes;
        sentTo.value = formatPhone(outcome.phone);
        step.value = 'code';
        void nextTick(() => codeInput.value?.focus());
    }
}

function confirm(): void {
    form.transform((data) => ({ ...data, phone: number.phone })).put(`/members/${props.memberId}/phone`, {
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
            <form v-if="step === 'number'" class="grid gap-4" data-test="replace-phone-form" @submit.prevent="send">
                <DialogHeader>
                    <DialogTitle>{{ __('Replace Mobile Number') }}</DialogTitle>
                    <DialogDescription>{{ __('Change the mobile number on this account, for example when the member has a new number.') }}</DialogDescription>
                </DialogHeader>

                <FormField :label="__('New Mobile Number')" for="replace-phone" :error="number.errors.phone">
                    <input
                        id="replace-phone"
                        v-model="number.phone"
                        class="inp tabular-nums"
                        inputmode="tel"
                        autocomplete="off"
                        required
                        :placeholder="__('e.g. 012 345 6789')"
                        :aria-invalid="!!number.errors.phone || undefined"
                        data-test="replace-phone-number"
                    />
                </FormField>

                <ul class="guard" data-test="replace-phone-guard">
                    <li>{{ __('An OTP goes to the new number. The number changes only when the member confirms the code; if the code is not confirmed, nothing changes.') }}</li>
                    <li>
                        {{
                            vouchers
                                ? __('Points, orders, vouchers and tier stay with this account. The old number, :phone, is released.', { phone })
                                : __('Points, orders and tier stay with this account. The old number, :phone, is released.', { phone })
                        }}
                    </li>
                    <li>{{ __('If the new number already belongs to another member, it cannot be used: Replace Mobile Number does not combine two accounts.') }}</li>
                </ul>

                <div class="flex justify-end gap-2">
                    <button type="button" class="page-btn page-btn--sec" @click="open = false">{{ __('Cancel') }}</button>
                    <button type="submit" class="page-btn" :disabled="number.processing" data-test="replace-phone-send">{{ __('Send OTP') }}</button>
                </div>
            </form>

            <form v-else class="grid gap-4" data-test="replace-phone-code-form" @submit.prevent="confirm">
                <DialogHeader>
                    <DialogTitle>{{ __('Confirm the New Number') }}</DialogTitle>
                    <DialogDescription>{{ __('A 6-digit code was sent by SMS to :phone. Ask the member to read it out.', { phone: sentTo }) }}</DialogDescription>
                </DialogHeader>

                <FormField :label="__('Code')" for="replace-phone-code" :error="form.errors.code">
                    <input
                        id="replace-phone-code"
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
                        data-test="replace-phone-code"
                    />
                </FormField>

                <p class="text-(length:--fs-sm) text-(--ink3)">
                    {{ __('The code works for :minutes minutes. Until it is confirmed, the account keeps :phone.', { minutes, phone }) }}
                    <button type="button" class="lnk-btn" :disabled="number.processing" data-test="replace-phone-resend" @click="send">{{ __('Resend code') }}</button>
                </p>

                <!-- A resend refused (too many codes): said here, with Back to change the number. -->
                <p v-if="number.errors.phone" class="form-note form-note--bad" role="alert"><IconAlertCircle aria-hidden="true" />{{ number.errors.phone }}</p>
                <p v-if="numberRefused" class="form-note form-note--bad" role="alert"><IconAlertCircle aria-hidden="true" />{{ numberRefused }}</p>

                <div class="flex justify-end gap-2">
                    <button type="button" class="page-btn page-btn--sec" @click="step = 'number'">{{ __('Back') }}</button>
                    <button type="submit" class="page-btn" :disabled="form.processing" data-test="replace-phone-confirm">{{ __('Confirm and Replace') }}</button>
                </div>
            </form>
        </DialogContent>
    </Dialog>
</template>
