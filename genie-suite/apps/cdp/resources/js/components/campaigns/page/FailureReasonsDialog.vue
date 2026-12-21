<script setup lang="ts">
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@genie/ui/components/dialog';
import { computed } from 'vue';
import { failureReasonLabel } from '@/campaignPage';
import { __ } from '@/i18n';

/**
 * What Each Reason Means (`campaign-page.js` `failReasons`, the tray's help): each reason a WhatsApp message failed,
 * in the tray's order, with what it means. v1.1 points to a help article; the CDP has none, so the help is here.
 */
const props = defineProps<{ reasons: string[] }>();
const open = defineModel<boolean>('open', { required: true });

const MEANINGS: Record<string, () => string> = {
    marketing_limit: () => __('Meta limits how many marketing messages each person gets from all businesses. It held this one back, so it was not delivered.'),
    not_on_whatsapp: () => __('The phone number has no WhatsApp account, so the message could not be delivered.'),
    wrong_number: () => __('The number is wrong, incomplete or no longer in use. Check the member\'s phone number.'),
    template_paused: () => __('Meta paused the template after low ratings from people who got it. Messages using it fail until Meta lifts the pause.'),
    rate_limited: () => __('Messages went out faster than Meta allows for your WhatsApp number, so Meta turned some away.'),
};

const rows = computed(() =>
    (props.reasons.length ? props.reasons : Object.keys(MEANINGS)).map((reason) => ({
        reason,
        label: failureReasonLabel(reason),
        meaning: MEANINGS[reason]?.() ?? __('Meta gave another reason, or none.'),
    })),
);
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-lg" data-test="failure-help-dialog">
            <DialogHeader>
                <DialogTitle>{{ __('What Each Reason Means') }}</DialogTitle>
                <DialogDescription>{{ __('Why WhatsApp messages in this breakdown failed.') }}</DialogDescription>
            </DialogHeader>
            <dl class="grid gap-3">
                <div v-for="row in rows" :key="row.reason" :data-test="`failure-meaning-${row.reason}`">
                    <dt class="font-semibold text-(--ink)">{{ row.label }}</dt>
                    <dd class="text-(length:--fs-sm) text-(--ink2)">{{ row.meaning }}</dd>
                </div>
            </dl>
            <div class="flex justify-end">
                <button type="button" class="page-btn page-btn--sec" @click="open = false">{{ __('Close') }}</button>
            </div>
        </DialogContent>
    </Dialog>
</template>
