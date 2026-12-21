<script setup lang="ts">
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@genie/ui/components/dialog';
import { router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import { __ } from '@/i18n';

/**
 * Promotion Spend (`campaign.html` editSpend): what was paid to promote a self-promote Campaign, in ringgit. It counts
 * in the Campaign's cost and ROI.
 */
const props = defineProps<{ campaignId: number; name: string; /** In sen. */ spend: number | null }>();
const open = defineModel<boolean>('open', { required: true });

const amount = ref('');
const error = ref<string | null>(null);
const saving = ref(false);

watch(open, (opened) => {
    if (opened) {
        amount.value = props.spend ? String(props.spend / 100) : '';
        error.value = null;
    }
});

function save(): void {
    saving.value = true;
    router.put(
        `/campaigns/${props.campaignId}/promotion-spend`,
        { promotion_spend: amount.value === '' ? null : amount.value },
        {
            preserveScroll: true,
            onSuccess: () => (open.value = false),
            onError: (errors) => (error.value = errors.promotion_spend ?? null),
            onFinish: () => (saving.value = false),
        },
    );
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-md">
            <form class="grid gap-4" data-test="promotion-spend-dialog" @submit.prevent="save">
                <DialogHeader>
                    <DialogTitle>{{ __('Promotion Spend') }}</DialogTitle>
                    <DialogDescription>
                        {{ __('What you paid to promote :name: influencer fees, boosted posts, printing. It counts in the campaign\'s cost and ROI.', { name }) }}
                    </DialogDescription>
                </DialogHeader>
                <div class="fld">
                    <label class="flex max-w-60 items-center gap-2">
                        <span class="text-(--ink3)">RM</span>
                        <input
                            v-model="amount"
                            class="inp"
                            type="number"
                            min="0"
                            step="50"
                            placeholder="0"
                            :aria-label="__('Promotion Spend')"
                            :aria-invalid="error ? true : undefined"
                            data-test="promotion-spend-input"
                            autofocus
                        />
                    </label>
                    <span v-if="error" class="fld-err" role="alert">{{ error }}</span>
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" class="page-btn page-btn--sec" @click="open = false">{{ __('Cancel') }}</button>
                    <button type="submit" class="page-btn" :disabled="saving" data-test="promotion-spend-save">{{ __('Save') }}</button>
                </div>
            </form>
        </DialogContent>
    </Dialog>
</template>
