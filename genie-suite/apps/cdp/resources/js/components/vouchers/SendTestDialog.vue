<script setup lang="ts">
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@genie/ui/components/dialog';
import { Link, useForm } from '@inertiajs/vue3';
import { IconAlertCircle, IconAlertTriangle } from '@tabler/icons-vue';
import { watch } from 'vue';
import { __ } from '@/i18n';
import type { VoucherTestPhone } from '@/types/cdp';

/**
 * Send to Test Members (CDP prototype v1.1 `voucher.html` `sendTestMembers()`, HITL 63 and 73): a copy of the Voucher
 * in the Wallets of the Members who have the Test Phones ticked (K2e). Those Preselected in Send Test are ticked to
 * begin with, as v1.1's `TESTERS` and the Campaign's Send Test. Only a Member has a Wallet, so a phone no Member has
 * can't be ticked. The Test Phones are Messaging settings', which staff who manage Campaigns reach from here.
 */
const props = defineProps<{
    voucherId: number;
    phones: VoucherTestPhone[];
    canAddPhone: boolean;
    /** Why the Voucher can't be tested now (paused), and what to do first: Send stays off. */
    blocked: string | null;
}>();

const open = defineModel<boolean>('open', { required: true });
const form = useForm<{ phones: number[] }>({ phones: [] });

watch(open, (opened) => {
    if (opened) {
        form.defaults({ phones: props.phones.filter((phone) => phone.member && phone.preselected).map((phone) => phone.id) });
        form.resetAndClearErrors();
    }
});

function toggle(id: number): void {
    form.phones = form.phones.includes(id) ? form.phones.filter((one) => one !== id) : [...form.phones, id];
}

function send(): void {
    form.post(`/vouchers/${props.voucherId}/test`, {
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
        },
    });
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-md">
            <form class="grid gap-4" data-test="send-test-form" @submit.prevent="send">
                <DialogHeader>
                    <DialogTitle>{{ __('Send to Test Members') }}</DialogTitle>
                    <DialogDescription>
                        {{ __('Puts this voucher in the wallets of the Members who have your test phones only, so staff can try it at the counter or in the app. Other Members get nothing, and test uses do not count in results.') }}
                    </DialogDescription>
                </DialogHeader>

                <div v-if="phones.length > 0" class="chks chks--col" role="group" :aria-label="__('Test phones')">
                    <label v-for="phone in phones" :key="phone.id" class="chk">
                        <input
                            type="checkbox"
                            :checked="form.phones.includes(phone.id)"
                            :disabled="!phone.member"
                            :data-test="`send-test-phone-${phone.id}`"
                            @change="toggle(phone.id)"
                        />
                        <span>
                            {{ phone.name ?? __('Staff phone') }}
                            <span class="tabular-nums text-(--ink3)">{{ phone.phone }}</span>
                            <span v-if="!phone.member" class="text-(--ink3)"> · {{ __('No Member has this phone') }}</span>
                        </span>
                    </label>
                </div>
                <p v-else class="form-note" data-test="send-test-none">
                    <IconAlertCircle aria-hidden="true" />
                    <span>{{ __('No test phones yet. A test phone is one staff use to try things, usually their own, signed up as a Member.') }}</span>
                </p>

                <p class="text-(length:--fs-sm) text-(--ink3)">
                    {{ __('Test copies take nothing from the caps. The order a test copy is used on is a real order and counts in sales.') }}
                    <Link v-if="canAddPhone" href="/messaging/test-phones" class="text-(--beely-blue)" data-test="send-test-manage">{{ __('Manage test phones in Messaging Setup') }}</Link>
                </p>

                <p v-if="blocked" class="form-note form-note--warn" role="status" data-test="send-test-blocked"><IconAlertTriangle aria-hidden="true" />{{ blocked }}</p>

                <p v-if="form.errors.phones" class="form-note form-note--bad" role="alert" data-test="send-test-error"><IconAlertCircle aria-hidden="true" />{{ form.errors.phones }}</p>

                <div class="flex justify-end gap-2">
                    <button type="button" class="page-btn page-btn--sec" @click="open = false">{{ __('Cancel') }}</button>
                    <button type="submit" class="page-btn" :disabled="form.processing || form.phones.length === 0 || blocked !== null" data-test="send-test-send">{{ __('Send') }}</button>
                </div>
            </form>
        </DialogContent>
    </Dialog>
</template>
