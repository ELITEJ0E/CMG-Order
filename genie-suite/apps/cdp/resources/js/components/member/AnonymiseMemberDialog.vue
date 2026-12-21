<script setup lang="ts">
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@genie/ui/components/dialog';
import { useForm } from '@inertiajs/vue3';
import { fieldClass } from '@/campaigns';
import FormField from '@/components/FormField.vue';
import { __ } from '@/i18n';

/**
 * Anonymise Account (CDP hi-fi v1.0 `member.html`'s dialog, HITL 10b, ADR-043): at the Member's request, their personal
 * data leaves every screen, and the Member ID stays with their orders and points. Opened from the profile's More menu.
 */
const props = defineProps<{ memberId: string }>();

const open = defineModel<boolean>('open', { required: true });

const form = useForm({ reason: '' });

function anonymise(): void {
    form.post(`/members/${props.memberId}/anonymise`, {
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
            <form class="grid gap-4" data-test="anonymise-form" @submit.prevent="anonymise">
                <DialogHeader>
                    <DialogTitle>{{ __('Anonymise Account') }}</DialogTitle>
                    <DialogDescription>
                        {{
                            __(
                                'Remove this Member\'s personal data: name, mobile, email, birthday, gender and notes. The Member ID is kept so past orders still add up. This cannot be undone; if they sign up again they get a new account and Member ID.',
                            )
                        }}
                    </DialogDescription>
                </DialogHeader>

                <p class="text-(length:--fs-sm) text-(--ink2)">
                    {{ __('Their points and any Vouchers in their wallet stay with the Member ID, so figures do not change, but nobody can use them. Their consent is withdrawn, and they leave every Segment and Campaign.') }}
                </p>

                <FormField id="anonymise-reason" :label="__('Reason (optional)')" :error="form.errors.reason">
                    <input
                        id="anonymise-reason"
                        v-model="form.reason"
                        maxlength="200"
                        autocomplete="off"
                        :class="fieldClass"
                        :placeholder="__('e.g. Asked by email on 28 Oct')"
                        data-test="anonymise-reason"
                    />
                </FormField>

                <div class="flex justify-end gap-2">
                    <button type="button" class="page-btn page-btn--sec" @click="open = false">{{ __('Cancel') }}</button>
                    <button type="submit" class="page-btn page-btn--danger" :disabled="form.processing" data-test="confirm-anonymise">{{ __('Anonymise Account') }}</button>
                </div>
            </form>
        </DialogContent>
    </Dialog>
</template>
