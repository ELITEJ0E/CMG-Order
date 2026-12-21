<script setup lang="ts">
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@genie/ui/components/dialog';
import { useForm } from '@inertiajs/vue3';
import { IconAlertCircle } from '@tabler/icons-vue';
import { computed, watch } from 'vue';
import Dropdown from '@/components/form/Dropdown.vue';
import FormField from '@/components/form/FormField.vue';
import { __ } from '@/i18n';

/**
 * Change Tier (CDP hi-fi v1.0 `member.html` More ▸ Change Tier, HITL 62): another of the programme's tiers, with a
 * reason, kept on the Member's tier history and in the Change Log. Moving down says what it takes away, as the
 * prototype's does, and, when their last 12 months still reach a higher tier, that their next order moves them back up.
 */
type TierOption = { code: string; name: string };

const props = defineProps<{
    memberId: string;
    /** The programme's tiers, lowest first. */
    tiers: TierOption[];
    current: TierOption | null;
    /** The tier the Member's qualifying points reach now (HITL 35). */
    byPoints: string | null;
}>();

const open = defineModel<boolean>('open', { required: true });
const form = useForm({ tier: '', note: '' });

const rank = (code: string | null): number => props.tiers.findIndex((tier) => tier.code === code);
const options = computed(() => props.tiers.map((tier) => ({ value: tier.code, label: tier.name })));
const movingDown = computed(() => props.current !== null && rank(form.tier) < rank(props.current.code));
const backUpTo = computed(() => (movingDown.value && rank(props.byPoints) > rank(form.tier) ? props.tiers[rank(props.byPoints)] : null));

watch(open, (opened) => {
    if (opened) {
        form.defaults({ tier: props.current?.code ?? '', note: '' });
        form.resetAndClearErrors();
    }
});

function save(): void {
    form.put(`/members/${props.memberId}/tier`, {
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
            <form class="grid gap-4" data-test="change-tier-form" @submit.prevent="save">
                <DialogHeader>
                    <DialogTitle>{{ __('Change Tier') }}</DialogTitle>
                    <DialogDescription>{{ __('Move this member to another tier, with a reason. Automatic tier reviews may change it again.') }}</DialogDescription>
                </DialogHeader>

                <div class="fld-pair">
                    <FormField :label="__('Tier')" for="change-tier" :error="form.errors.tier">
                        <Dropdown id="change-tier" v-model="form.tier" :options="options" :aria-label="__('Tier')" :invalid="!!form.errors.tier" test-id="change-tier-tier" />
                    </FormField>
                    <FormField :label="__('Reason')" for="change-tier-note" :error="form.errors.note">
                        <input
                            id="change-tier-note"
                            v-model="form.note"
                            class="inp"
                            required
                            maxlength="500"
                            autocomplete="off"
                            :placeholder="__('Why')"
                            :aria-invalid="!!form.errors.note || undefined"
                            data-test="change-tier-note"
                        />
                    </FormField>
                </div>

                <p v-if="movingDown && current" class="form-note form-note--bad" role="status" data-test="change-tier-down">
                    <IconAlertCircle aria-hidden="true" />
                    <span>
                        {{ __('Moving down takes away the :tier benefits from today.', { tier: current.name }) }}
                        <template v-if="backUpTo">{{ __('Their qualifying points still reach :tier, so their next order moves them back up.', { tier: backUpTo.name }) }}</template>
                    </span>
                </p>

                <div class="flex justify-end gap-2">
                    <button type="button" class="page-btn page-btn--sec" @click="open = false">{{ __('Cancel') }}</button>
                    <button type="submit" class="page-btn" :disabled="form.processing || form.tier === current?.code" data-test="change-tier-save">{{ __('Change Tier') }}</button>
                </div>
            </form>
        </DialogContent>
    </Dialog>
</template>
