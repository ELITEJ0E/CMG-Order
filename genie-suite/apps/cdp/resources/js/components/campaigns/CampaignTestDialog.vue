<script setup lang="ts">
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@genie/ui/components/dialog';
import { Link, router } from '@inertiajs/vue3';
import { IconAlertCircle } from '@tabler/icons-vue';
import { computed, ref, watch } from 'vue';
import type { MessagePlan } from '@/campaignBuilder';
import { __ } from '@/i18n';
import { sendChannelLabel } from '@/messaging';
import type { SendChannel } from '@/messaging';
import type { TestPhone } from '@/types/cdp';

/**
 * Send Test (`sendTest`): the message as it is, on each channel it uses, to the Test Phones ticked (those preselected
 * in Messaging Setup to begin with) and up to five phones typed here for this test only. Members' details fill the
 * blanks where the phone is a Member's; a test gives no voucher, and is not counted in results. The builder's, and a
 * scheduled Campaign's from its First Message (K6c), and an Automation's (K8b), each with its plan.
 */
const props = defineProps<{ plan: MessagePlan; testPhones: TestPhone[]; channelOrder: SendChannel[] }>();
const open = defineModel<boolean>('open', { required: true });

const ticked = ref<number[]>([]);
const once = ref<{ name: string; phone: string }[]>([]);
const typed = ref({ name: '', phone: '' });
const typedBad = ref(false);
const sending = ref(false);

watch(open, (opened) => {
    if (opened) {
        ticked.value = props.testPhones.filter((phone) => phone.preselected).map((phone) => phone.id);
        once.value = [];
        typed.value = { name: '', phone: '' };
        typedBad.value = false;
    }
});

function toggle(id: number): void {
    ticked.value = ticked.value.includes(id) ? ticked.value.filter((one) => one !== id) : [...ticked.value, id];
}

/** A Malaysian mobile: 01 and 8 or 9 more digits, with or without +60. */
function add(): void {
    let digits = typed.value.phone.replace(/\D/g, '');
    digits = digits.startsWith('60') ? digits.slice(1) : digits;
    typedBad.value = !/^01\d{8,9}$/.test(digits);

    if (typedBad.value || once.value.length >= 5) {
        return;
    }

    once.value.push({ name: typed.value.name.trim(), phone: digits });
    typed.value = { name: '', phone: '' };
}

const count = computed(() => ticked.value.length + once.value.length);
const via = computed(() => props.channelOrder.filter((channel) => props.plan.channels.includes(channel)).map(sendChannelLabel).join(', '));

function send(): void {
    sending.value = true;
    router.post(
        '/campaigns/build/test',
        { ...props.plan, test_phones: ticked.value, test_once: once.value.map((one) => one.phone) },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => (open.value = false),
            onFinish: () => (sending.value = false),
        },
    );
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-md">
            <form class="grid gap-4" data-test="test-form" @submit.prevent="send">
                <DialogHeader>
                    <DialogTitle>{{ __('Send Test') }}</DialogTitle>
                    <DialogDescription>
                        {{ __('Sends a test message to the selected staff phones with sample member details filled in, via :channels. Test sends are not counted in results.', { channels: via }) }}
                    </DialogDescription>
                </DialogHeader>

                <div class="chks chks--col" role="group" :aria-label="__('Test phones')">
                    <label v-for="phone in testPhones" :key="phone.id" class="chk">
                        <input type="checkbox" :checked="ticked.includes(phone.id)" :data-test="`test-phone-${phone.id}`" @change="toggle(phone.id)" />
                        <span>
                            <template v-if="phone.name">{{ phone.name }}, </template><span class="tabular-nums">{{ phone.phone }}</span>
                        </span>
                    </label>
                    <label v-for="(one, index) in once" :key="`once-${index}`" class="chk">
                        <input type="checkbox" checked @change="once.splice(index, 1)" />
                        <span>
                            <template v-if="one.name">{{ one.name }}, </template><span class="tabular-nums">{{ one.phone }}</span>
                            <span class="text-(--ink3)"> {{ __('(this test only)') }}</span>
                        </span>
                    </label>
                    <p v-if="testPhones.length === 0 && once.length === 0" class="form-note"><IconAlertCircle aria-hidden="true" />{{ __('No test phones yet. Add one below for this test.') }}</p>
                </div>

                <div class="fld">
                    <span class="fld-l">{{ __('Add a staff phone') }}</span>
                    <div class="tadd-row">
                        <input v-model="typed.name" class="inp" :placeholder="__('Name (optional)')" :aria-label="__('Name')" maxlength="60" />
                        <input
                            v-model="typed.phone"
                            class="inp"
                            placeholder="012-345 6789"
                            inputmode="tel"
                            :aria-label="__('Mobile number')"
                            :aria-invalid="typedBad || undefined"
                            data-test="test-once-phone"
                            @keydown.enter.prevent="add"
                        />
                        <button type="button" class="page-btn page-btn--sec page-btn--sm" :disabled="once.length >= 5" data-test="test-once-add" @click="add">{{ __('Add') }}</button>
                    </div>
                    <span v-if="typedBad" class="fld-err" role="alert">{{ __('Enter a Malaysian mobile number, for example 012-345 6789.') }}</span>
                </div>

                <p class="text-(length:--fs-sm) text-(--ink3)">
                    {{ __('Test sends skip quiet hours and the weekly limit.') }}
                    <Link href="/messaging/test-phones" class="text-(--beely-blue)">{{ __('Test Phones') }}</Link>
                </p>

                <div class="flex justify-end gap-2">
                    <button type="button" class="page-btn page-btn--sec" @click="open = false">{{ __('Cancel') }}</button>
                    <button type="submit" class="page-btn" :disabled="sending || count === 0" data-test="test-send">{{ __('Send Test') }}</button>
                </div>
            </form>
        </DialogContent>
    </Dialog>
</template>
