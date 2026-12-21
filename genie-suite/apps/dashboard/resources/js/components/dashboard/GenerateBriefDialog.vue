<script setup lang="ts">
import { Button } from '@genie/ui/components/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@genie/ui/components/dialog';
import { Input } from '@genie/ui/components/input';
import { Label } from '@genie/ui/components/label';
import { useForm } from '@inertiajs/vue3';
import { watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { __ } from '@/i18n';
import { store as generateBrief } from '@/routes/daily-brief';

/**
 * Today's Brief's demo Generate: the closing date the AI Engine writes the
 * brief from, offered first as the demo's (ai_engine.daily_brief.demo_closing_date,
 * the mock data's last full trading day). Each opening starts from it again.
 */
const props = defineProps<{
    open: boolean;
    closingDate: string;
}>();

const emit = defineEmits<{
    'update:open': [boolean];
    started: [];
}>();

const form = useForm({ closing_date: props.closingDate });

/** Today in the browser: the latest day with trading; the server checks it too. */
function today(): string {
    const now = new Date();
    const pad = (n: number) => String(n).padStart(2, '0');

    return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;
}

watch(
    () => props.open,
    (open) => {
        if (open) {
            form.closing_date = props.closingDate;
            form.clearErrors();
        }
    },
);

function submit() {
    form.post(generateBrief.url(), {
        only: ['brief', 'briefDemo'],
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => {
            emit('update:open', false);
            emit('started');
        },
    });
}
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="sm:max-w-md">
            <form class="grid gap-4" @submit.prevent="submit">
                <DialogHeader>
                    <DialogTitle>{{ __('Generate a brief') }}</DialogTitle>
                    <DialogDescription>
                        {{
                            __(
                                'Beely writes the brief from the trading day you pick.',
                            )
                        }}
                    </DialogDescription>
                </DialogHeader>

                <div class="grid gap-2">
                    <Label for="brief-closing-date">{{
                        __('Closing date')
                    }}</Label>
                    <Input
                        id="brief-closing-date"
                        v-model="form.closing_date"
                        type="date"
                        required
                        :max="today()"
                        :aria-invalid="!!form.errors.closing_date"
                    />
                    <InputError :message="form.errors.closing_date" />
                </div>

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="emit('update:open', false)"
                    >
                        {{ __('Cancel') }}
                    </Button>
                    <Button
                        type="submit"
                        :disabled="form.processing || !form.closing_date"
                    >
                        {{ __('Generate') }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
