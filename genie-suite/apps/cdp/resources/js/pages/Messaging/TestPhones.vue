<script setup lang="ts">
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@genie/ui/components/dialog';
import { router, useForm } from '@inertiajs/vue3';
import { IconPlus } from '@tabler/icons-vue';
import { ref } from 'vue';
import FormField from '@/components/form/FormField.vue';
import MessagingSetupTabs from '@/components/messaging/MessagingSetupTabs.vue';
import SettingNote from '@/components/settings/SettingNote.vue';
import SettingRow from '@/components/settings/SettingRow.vue';
import SettingSwitch from '@/components/settings/SettingSwitch.vue';
import ViewSection from '@/components/settings/ViewSection.vue';
import { __ } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import { switchToast, undoToast } from '@/toasts';
import type { TestPhone } from '@/types/cdp';

/**
 * Test Phones, Messaging Setup's fourth tab (CDP prototype v1.1 `test-phones.html`, K2e and K4): the staff phones Send
 * Test goes to, a Member's or not. Add Phone on the heading opens a small dialog (Name, and Mobile Number after a fixed
 * +60); a bad number keeps the dialog open with the message under the field, and what was typed stays. Each row has an
 * instant switch for Preselected in Send Test and a Remove; adding, removing and the switch each toast with an Undo (W12).
 * A push test reaches only a Member with the app, so a row says when it cannot.
 */
const props = defineProps<{ testPhones: TestPhone[]; maxTestPhones: number }>();

const adding = ref(false);
const form = useForm({ name: '', phone: '' });

function openAdd(): void {
    form.reset();
    form.clearErrors();
    adding.value = true;
}

function add(): void {
    const before = new Set(props.testPhones.map((row) => row.id));

    // The prefix is fixed, so what is typed is the number after +60; a number typed whole (012…, 6012…) is kept.
    form.transform((data) => ({ ...data, phone: data.phone.replace(/\D/g, '').startsWith('1') ? `+60 ${data.phone}` : data.phone })).post('/messaging/test-phones', {
        preserveScroll: true,
        onSuccess: () => {
            adding.value = false;
            // Undo takes off the phone this added: the one the list did not have before.
            const added = props.testPhones.find((row) => !before.has(row.id));

            if (added) {
                undoToast(__('Test phone added'), () => router.delete(`/messaging/test-phones/${added.id}`, { preserveScroll: true }));
            }
        },
    });
}

function phoneName(row: TestPhone): string {
    return row.name ?? __('Staff phone');
}

/** The switch saves at once; its toast's Undo saves it back, without a toast of its own. */
function preselect(row: TestPhone, preselected: boolean, toast = true): void {
    router.patch(`/messaging/test-phones/${row.id}`, { preselected }, {
        preserveScroll: true,
        onSuccess: () => toast && switchToast(__('Preselected in Send Test for :name', { name: phoneName(row) }), preselected, () => preselect(row, !preselected, false)),
    });
}

/** Undo puts the same phone back in its place, as it was: its name, number and Preselected (`test-phones.html`). */
function remove(row: TestPhone): void {
    router.delete(`/messaging/test-phones/${row.id}`, {
        preserveScroll: true,
        onSuccess: () => undoToast(__(':name removed', { name: phoneName(row) }), () => router.post(`/messaging/test-phones/${row.id}/restore`, {}, { preserveScroll: true })),
    });
}

function reach(row: TestPhone): string {
    if (!row.member) {
        return __('No Member has this phone: push tests skip it.');
    }

    return row.devices === 0 ? __('A Member\'s, without the app: push tests skip it.') : __('A Member\'s, with the app');
}
</script>

<template>
    <CdpLayout :title="__('Messaging Setup')">
        <MessagingSetupTabs />

        <div class="vstack">
            <ViewSection :title="__('Test Phones')" :scope="__('Send Test in the campaign builder sends to these phones.')" data-test="test-phones">
                <template #action>
                    <button
                        v-if="testPhones.length < maxTestPhones"
                        type="button"
                        class="page-btn page-btn--sec page-btn--sm"
                        data-test="add-test-phone"
                        @click="openAdd"
                    >
                        <IconPlus aria-hidden="true" />{{ __('Add Phone') }}
                    </button>
                </template>
                <template v-if="testPhones.length > 0">
                    <div class="mac-row tp-head" aria-hidden="true">
                        <span>{{ __('Phone') }}</span>
                        <div class="tp-acts">
                            <span class="tp-sw">{{ __('Preselected in Send Test') }}</span>
                            <span class="page-btn page-btn--sec page-btn--sm invisible">{{ __('Remove') }}</span>
                        </div>
                    </div>
                    <SettingRow v-for="row in testPhones" :key="row.id" :label="phoneName(row)" :data-test="`test-phone-${row.id}`">
                        <template #label>
                            <div class="min-w-0">
                                <div class="mac-row-k whitespace-normal">{{ phoneName(row) }}</div>
                                <div class="mac-row-d tabular-nums">{{ row.phone }} · {{ reach(row) }}</div>
                            </div>
                        </template>
                        <div class="tp-acts">
                            <span class="tp-sw">
                                <SettingSwitch
                                    :model-value="row.preselected"
                                    :name="__('Preselected in Send Test for :name', { name: phoneName(row) })"
                                    data-test="preselect-test-phone"
                                    @update:model-value="(on: boolean) => preselect(row, on)"
                                />
                            </span>
                            <button
                                type="button"
                                class="page-btn page-btn--sec page-btn--sm"
                                :aria-label="__('Remove :name', { name: row.name ?? row.phone })"
                                data-test="remove-test-phone"
                                @click="remove(row)"
                            >
                                {{ __('Remove') }}
                            </button>
                        </div>
                    </SettingRow>
                </template>
                <div v-else class="mac-row">
                    <div class="mac-row-d" data-test="no-test-phones">{{ __('No test phones yet.') }}</div>
                </div>
            </ViewSection>
            <SettingNote>{{ __('Tests skip quiet hours and the weekly limit, and are not counted in results. Up to :count phones.', { count: maxTestPhones }) }}</SettingNote>
        </div>

        <Dialog v-model:open="adding">
            <DialogContent class="sm:max-w-[440px]">
                <form class="grid gap-4" data-test="add-test-phone-form" @submit.prevent="add">
                    <DialogHeader>
                        <DialogTitle>{{ __('Add Phone') }}</DialogTitle>
                        <DialogDescription class="sr-only">{{ __('Send Test in the campaign builder sends to these phones.') }}</DialogDescription>
                    </DialogHeader>
                    <FormField for="test-phone-name" :label="__('Name')" optional :error="form.errors.name">
                        <input id="test-phone-name" v-model="form.name" class="inp w-full" autocomplete="off" maxlength="60" data-test="test-phone-name" />
                    </FormField>
                    <FormField for="test-phone" :label="__('Mobile Number')" :error="form.errors.phone">
                        <span class="affix w-56" :class="{ 'is-bad': !!form.errors.phone }">
                            <span aria-hidden="true">+60</span>
                            <input
                                id="test-phone"
                                v-model="form.phone"
                                inputmode="tel"
                                placeholder="12-345 6789"
                                autocomplete="off"
                                :aria-invalid="!!form.errors.phone || undefined"
                                data-test="test-phone"
                                @input="form.clearErrors('phone')"
                            />
                        </span>
                    </FormField>
                    <div class="flex justify-end gap-2">
                        <button type="button" class="page-btn page-btn--sec" @click="adding = false">{{ __('Cancel') }}</button>
                        <button type="submit" class="page-btn" :disabled="form.processing || form.phone.trim() === ''" data-test="save-test-phone">{{ __('Add Phone') }}</button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    </CdpLayout>
</template>
