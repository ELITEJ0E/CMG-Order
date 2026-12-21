<script setup lang="ts">
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@genie/ui/components/dialog';
import { useForm } from '@inertiajs/vue3';
import { watch } from 'vue';
import Dropdown from '@/components/form/Dropdown.vue';
import FormField from '@/components/FormField.vue';
import { __ } from '@/i18n';
import { requestViaLabel } from '@/members';
import type { ConsentRequestVia } from '@/types/cdp';

/**
 * Do Not Direct Market (CDP prototype v1.1 `member.html` `act('dnd')`, HITL 10a): at the Member's request, withdraw their
 * consent on every channel, recorded with who did it and how the request came in. While it stands, the same dialog
 * allows marketing again, giving back the channels it withdrew, when the Member has asked for it.
 */
const props = defineProps<{
    memberId: string;
    /** Their Do Not Direct Market stands: the dialog lifts it. */
    standing: boolean;
}>();

const open = defineModel<boolean>('open', { required: true });
const VIA: ConsentRequestVia[] = ['outlet_call', 'hq_crm'];
const form = useForm<{ via: ConsentRequestVia }>({ via: 'outlet_call' });

watch(open, (opened) => {
    if (opened) {
        form.reset();
        form.clearErrors();
    }
});

function save(): void {
    form.post(props.standing ? `/members/${props.memberId}/allow-marketing` : `/members/${props.memberId}/do-not-market`, {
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
            <form class="grid gap-4" data-test="do-not-market-form" @submit.prevent="save">
                <DialogHeader>
                    <DialogTitle>{{ __('Do Not Direct Market') }}</DialogTitle>
                    <DialogDescription v-if="standing">{{ __('Remove Do Not Direct Market. Only do this when the member has asked to receive marketing again.') }}</DialogDescription>
                    <DialogDescription v-else>{{
                        __('Stop all marketing to this Member: every Broadcast and Automation, on every channel. Their account, points and sign-in codes are not affected.')
                    }}</DialogDescription>
                </DialogHeader>

                <template v-if="!standing">
                    <FormField id="do-not-market-via" :label="__('Source')" :error="form.errors.via">
                        <Dropdown
                            id="do-not-market-via"
                            v-model="form.via"
                            :options="VIA.map((via) => ({ value: via, label: requestViaLabel(via) }))"
                            :aria-label="__('Source')"
                            :invalid="!!form.errors.via"
                            test-id="do-not-market-via"
                        />
                    </FormField>

                    <p class="text-(length:--fs-sm) text-(--ink3)">{{ __('An opt-out from a message is recorded automatically; this records it by hand.') }}</p>
                </template>

                <div class="flex justify-end gap-2">
                    <button type="button" class="page-btn page-btn--sec" @click="open = false">{{ __('Cancel') }}</button>
                    <button type="submit" class="page-btn" :disabled="form.processing" data-test="confirm-do-not-market">{{ standing ? __('Allow Marketing') : __('Do Not Direct Market') }}</button>
                </div>
            </form>
        </DialogContent>
    </Dialog>
</template>
