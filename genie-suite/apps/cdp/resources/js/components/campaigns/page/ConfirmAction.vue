<script setup lang="ts">
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@genie/ui/components/dialog';

/**
 * A Campaign page action that asks first (`campaign.html` endCampaign, cancelSend; K6c): what it will do, then the way
 * back and the action, which reads as danger.
 */
defineProps<{
    title: string;
    description: string;
    keep: string;
    action: string;
    busy?: boolean;
    testId: string;
}>();

const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ confirm: [] }>();
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-md">
            <form class="grid gap-4" :data-test="`${testId}-dialog`" @submit.prevent="emit('confirm')">
                <DialogHeader>
                    <DialogTitle>{{ title }}</DialogTitle>
                    <DialogDescription>{{ description }}</DialogDescription>
                </DialogHeader>
                <div class="flex justify-end gap-2">
                    <button type="button" class="page-btn page-btn--sec" @click="open = false">{{ keep }}</button>
                    <button type="submit" class="page-btn page-btn--danger" :disabled="busy" :data-test="`${testId}-confirm`">{{ action }}</button>
                </div>
            </form>
        </DialogContent>
    </Dialog>
</template>
