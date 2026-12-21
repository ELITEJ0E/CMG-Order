<script setup lang="ts">
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@genie/ui/components/dialog';
import { useForm } from '@inertiajs/vue3';
import { IconAlertCircle } from '@tabler/icons-vue';
import { watch } from 'vue';
import { __, formatDate } from '@/i18n';

/**
 * Cancel the change to the loyalty rules waiting to start (HITL 39): it never starts, and the rules in force stay.
 */
const props = defineProps<{ startsOn: string }>();

const open = defineModel<boolean>('open', { required: true });
const form = useForm({});

watch(open, (opened) => {
    if (opened) {
        form.clearErrors();
    }
});

function cancelChange(): void {
    form.delete('/loyalty/waiting', {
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
            <form class="grid gap-4" data-test="cancel-change-form" @submit.prevent="cancelChange">
                <DialogHeader>
                    <DialogTitle>{{ __('Cancel the Change') }}</DialogTitle>
                    <DialogDescription>{{ __('The change saved to start on :day will not start. The rules now stay as they are.', { day: formatDate(props.startsOn) }) }}</DialogDescription>
                </DialogHeader>

                <p v-if="(form.errors as Record<string, string>).waiting" class="fld-err" role="alert"><IconAlertCircle aria-hidden="true" />{{ (form.errors as Record<string, string>).waiting }}</p>

                <div class="flex justify-end gap-2">
                    <button type="button" class="page-btn page-btn--sec" @click="open = false">{{ __('Keep It') }}</button>
                    <button type="submit" class="page-btn" :disabled="form.processing" data-test="confirm-cancel-change">{{ __('Cancel the Change') }}</button>
                </div>
            </form>
        </DialogContent>
    </Dialog>
</template>
