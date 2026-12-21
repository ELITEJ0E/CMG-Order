<script setup lang="ts">
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@genie/ui/components/dialog';
import { Input } from '@genie/ui/components/input';
import { useForm } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import Dropdown from '@/components/form/Dropdown.vue';
import FormField from '@/components/FormField.vue';
import { __, formatNumber } from '@/i18n';

/**
 * Adjust Points (CDP prototype v1.1 `member.html` `act('points')`): add or remove points with a reason from v1.1's list,
 * recorded on the Member's Points Ledger with who did it. The reason is kept as it reads (`AdjustPointsRequest::REASONS`).
 */
const props = defineProps<{
    memberId: string;
    balance: number;
    /** The reasons to choose from, the first chosen to start with (`AdjustPointsRequest::REASONS`). */
    reasons: string[];
}>();

const open = defineModel<boolean>('open', { required: true });
const change = ref<'add' | 'remove'>('add');
const form = useForm<{ points: string; note: string }>({ points: '', note: props.reasons[0] ?? '' });

watch(open, (opened) => {
    if (opened) {
        change.value = 'add';
        form.reset();
        form.clearErrors();
    }
});

function save(): void {
    form.transform((data) => ({ points: (change.value === 'remove' ? -1 : 1) * Math.abs(Number(data.points)), note: data.note })).post(`/members/${props.memberId}/points`, {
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
            <form class="grid gap-4" data-test="adjust-points-form" @submit.prevent="save">
                <DialogHeader>
                    <DialogTitle>{{ __('Adjust Points') }}</DialogTitle>
                    <DialogDescription>{{ __('Add or remove points, with a reason. The change applies straight away and is kept on the Member\'s points history.') }}</DialogDescription>
                </DialogHeader>

                <div class="flex flex-wrap items-end gap-3">
                    <div class="grid gap-1.5">
                        <span class="text-(length:--fs-sm) font-medium text-(--ink2)">{{ __('Change') }}</span>
                        <div class="seg-switch" role="group" :aria-label="__('Change')">
                            <button type="button" :aria-pressed="change === 'add'" data-test="adjust-add" @click="change = 'add'">{{ __('Add') }}</button>
                            <button type="button" :aria-pressed="change === 'remove'" data-test="adjust-remove" @click="change = 'remove'">{{ __('Remove') }}</button>
                        </div>
                    </div>
                    <FormField id="adjust-points" :label="__('Points')" :error="form.errors.points" class="w-36">
                        <Input id="adjust-points" v-model="form.points" type="number" min="1" step="1" required :placeholder="__('e.g. 100')" data-test="adjust-points-amount" />
                    </FormField>
                </div>

                <FormField id="adjust-note" :label="__('Reason')" :error="form.errors.note">
                    <Dropdown
                        id="adjust-note"
                        v-model="form.note"
                        :options="reasons.map((reason) => ({ value: reason, label: __(reason) }))"
                        :aria-label="__('Reason')"
                        :invalid="!!form.errors.note"
                        test-id="adjust-points-note"
                    />
                </FormField>

                <p class="text-(length:--fs-sm) text-(--ink3)" data-test="adjust-points-hint">
                    {{ __('A balance cannot go below zero. This member has :points points.', { points: formatNumber(balance) }) }}
                </p>

                <div class="flex justify-end gap-2">
                    <button type="button" class="page-btn page-btn--sec" @click="open = false">{{ __('Cancel') }}</button>
                    <button type="submit" class="page-btn" :disabled="form.processing" data-test="save-adjustment">{{ __('Save Adjustment') }}</button>
                </div>
            </form>
        </DialogContent>
    </Dialog>
</template>
