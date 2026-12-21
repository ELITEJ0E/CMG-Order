<script setup lang="ts">
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@genie/ui/components/dialog';
import { router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { inQuietHours, malaysianTime } from '@/campaignBuilder';
import type { ReadinessCheck } from '@/campaignBuilder';
import type { FollowUpChoice } from '@/campaignPage';
import { dayOf } from '@/campaignPage';
import ReadinessRows from '@/components/campaigns/page/ReadinessRows.vue';
import { __, formatDate, formatMoney, formatNumber } from '@/i18n';
import { clockText } from '@/messaging';

/**
 * Follow Up (`campaign.html` followUp): once, now, to Members this Campaign already messaged who have not ordered since
 * its first send, or not used its Voucher, with the Beely starter Reminder (No voucher: come by soon without a Voucher)
 * once approved, else the message its latest send went out with, and no second Voucher. Who Gets It and its cost at
 * most; the quiet hours hold it until they end.
 */
const props = defineProps<{
    campaignId: number;
    name: string;
    choice: FollowUpChoice;
    hasVoucher: boolean;
    rules: { quietFrom: string; quietUntil: string };
}>();
const open = defineModel<boolean>('open', { required: true });
defineSlots<{ default?: () => unknown }>();

type Who = 'not_ordered' | 'not_used';

const who = ref<Who>('not_ordered');
const sending = ref(false);

watch(open, (opened) => opened && (who.value = 'not_ordered'));

const choices = computed(() => [
    {
        value: 'not_ordered' as Who,
        title: props.choice.since ? __('Have not ordered since :date', { date: formatDate(dayOf(props.choice.since)) }) : __('Have not ordered since'),
        count: props.choice.notOrdered,
    },
    ...(props.choice.notUsed === null ? [] : [{ value: 'not_used' as Who, title: __('Have not used the voucher'), count: props.choice.notUsed }]),
]);
// v1.1: "Starter template Reminder. One follow-up per campaign, with no second voucher."
const messageHint = computed(() => {
    const what = props.choice.message.starter
        ? __('Starter template :name.', { name: props.choice.message.starter.name })
        : __('The message its last send went out with.');

    return props.hasVoucher ? `${what} ${__('One follow-up per campaign, with no second voucher.')}` : `${what} ${__('One follow-up per campaign.')}`;
});
const picked = computed(() => choices.value.find((choice) => choice.value === who.value)?.count ?? 0);
const cost = computed(() => Math.ceil(picked.value * props.choice.perMember));

// Read as the dialog opens, so the clock is the one it is sent by.
const quiet = computed((): ReadinessCheck => {
    const from = clockText(props.rules.quietFrom);
    const until = clockText(props.rules.quietUntil);

    return open.value && inQuietHours(malaysianTime(), props.rules.quietFrom, props.rules.quietUntil)
        ? { key: 'quiet', kind: 'warn', counted: true, lead: __('Quiet hours (:from to :until).', { from, until }), text: __('It goes out at :until.', { until }) }
        : { key: 'quiet', kind: 'pos', counted: true, lead: __('Outside quiet hours'), text: __('(:from to :until), so it goes out now.', { from, until }) };
});

function send(): void {
    sending.value = true;
    router.post(
        `/campaigns/${props.campaignId}/follow-up`,
        { who: who.value },
        { preserveScroll: true, onSuccess: () => (open.value = false), onFinish: () => (sending.value = false) },
    );
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-lg">
            <form class="grid gap-4" data-test="follow-up-dialog" @submit.prevent="send">
                <DialogHeader>
                    <DialogTitle>{{ __('Follow Up: :name', { name }) }}</DialogTitle>
                    <DialogDescription class="sr-only">{{ __('Message the members this campaign already messaged who have not acted yet.') }}</DialogDescription>
                </DialogHeader>

                <div class="fld">
                    <span class="fld-l">{{ __('Who') }}</span>
                    <div class="ogrid" role="radiogroup" :aria-label="__('Who')">
                        <label v-for="choice in choices" :key="choice.value" class="ochip" :class="{ on: who === choice.value }" :data-test="`follow-up-${choice.value}`">
                            <input v-model="who" type="radio" name="follow-up-who" :value="choice.value" class="sr-only" />
                            <span class="ochip-top"><b>{{ choice.title }}</b><i class="ochip-rad" aria-hidden="true" /></span>
                            <span>{{ choice.count === 1 ? __('1 member') : __(':count members', { count: formatNumber(choice.count) }) }}</span>
                        </label>
                    </div>
                    <p class="fld-hint">{{ __('Only members this campaign already messaged, so its results stay in one place.') }}</p>
                </div>

                <div class="fld">
                    <span class="fld-l">{{ __('Who Gets It') }}</span>
                    <dl class="rail-rows" data-test="follow-up-who-gets-it">
                        <div>
                            <dt>{{ __('Picked') }}</dt>
                            <dd class="text-right tabular-nums">{{ formatNumber(picked) }}</dd>
                        </div>
                        <div>
                            <dt>{{ __('Messaging cost, at most') }}</dt>
                            <dd class="text-right tabular-nums">{{ formatMoney(cost, 'MYR') }}</dd>
                        </div>
                    </dl>
                    <p class="fld-hint">{{ __('Members who opted out or are at the weekly limit are left out as it sends.') }}</p>
                </div>

                <!-- The card is titled Message. -->
                <div class="fld">
                    <slot />
                    <p class="fld-hint" data-test="follow-up-message-hint">{{ messageHint }}</p>
                </div>

                <ReadinessRows :checks="[quiet]" />

                <div class="flex flex-wrap items-center justify-end gap-2">
                    <span v-if="picked === 0" id="follow-up-why" class="mr-auto text-(length:--fs-sm) font-semibold text-(--warn)">{{ __('Nobody is left to message.') }}</span>
                    <button type="button" class="page-btn page-btn--sec" @click="open = false">{{ __('Cancel') }}</button>
                    <button
                        type="submit"
                        class="page-btn"
                        :disabled="sending || picked === 0"
                        :aria-describedby="picked === 0 ? 'follow-up-why' : undefined"
                        data-test="follow-up-send"
                    >
                        {{ __('Send Follow-up Now') }}
                    </button>
                </div>
            </form>
        </DialogContent>
    </Dialog>
</template>
