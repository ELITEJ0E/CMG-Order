<script setup lang="ts">
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@genie/ui/components/dialog';
import { router, useForm } from '@inertiajs/vue3';
import { IconAlertCircle, IconPlus, IconX } from '@tabler/icons-vue';
import { ref } from 'vue';
import FormField from '@/components/form/FormField.vue';
import SettingRow from '@/components/settings/SettingRow.vue';
import SettingSwitch from '@/components/settings/SettingSwitch.vue';
import ViewSection from '@/components/settings/ViewSection.vue';
import { __ } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import { switchToast, undoToast } from '@/toasts';
import type { VoucherSettings } from '@/types/cdp';

/**
 * The Tenant's Voucher settings (ADR-041) on the settings view sections every other settings page uses (CDP prototype
 * v1.1 `shell.js` `BK.vsec`, SH-16), as v1.1 has no Voucher Settings page. Each on/off setting is an instant switch that
 * saves at once and toasts with Undo; Cap Alerts reads its emails, with a neutral Edit on its heading that opens a small
 * dialog, saved in place with Undo.
 */
const props = defineProps<{ settings: VoucherSettings; maxAlertEmails: number }>();

type Switch = 'with_promotions' | 'points_on_cash_vouchers';

/** A switch saves only itself; its toast's Undo saves it back, without a toast of its own. */
function setSwitch(key: Switch, name: string, on: boolean, toast = true): void {
    router.put('/vouchers/settings', { [key]: on }, {
        preserveScroll: true,
        onSuccess: () => toast && switchToast(name, on, () => setSwitch(key, name, !on, false)),
    });
}

const form = useForm<{ alert_emails: string[] }>({ alert_emails: [] });
const editing = ref(false);

function edit(): void {
    form.defaults({ alert_emails: props.settings.alert_emails.length ? [...props.settings.alert_emails] : [''] });
    form.reset();
    form.clearErrors();
    editing.value = true;
}

function emailError(index: number): string | undefined {
    return (form.errors as Record<string, string | undefined>)[`alert_emails.${index}`];
}

function save(): void {
    const was = [...props.settings.alert_emails];

    form.put('/vouchers/settings', {
        preserveScroll: true,
        onSuccess: () => {
            editing.value = false;
            undoToast(__('Cap alert emails saved'), () => router.put('/vouchers/settings', { alert_emails: was }, { preserveScroll: true }));
        },
    });
}
</script>

<template>
    <CdpLayout :title="__('Voucher Settings')" back-href="/vouchers">
        <div class="vstack" data-test="voucher-settings">
            <ViewSection :title="__('Discount Vouchers and Promotions')" :scope="__('Whether a discount voucher can be used on an order that already has a POS promotion.')" data-test="promotions-section">
                <SettingRow
                    :label="__('Allow Discount Vouchers with Promotions')"
                    :desc="__('Off: the app says the voucher cannot be used while a promotion is on the bill. Cash vouchers are payment, so they always can.')"
                >
                    <SettingSwitch
                        :model-value="settings.with_promotions"
                        :name="__('Discount vouchers with promotions')"
                        data-test="with-promotions"
                        @update:model-value="(on: boolean) => setSwitch('with_promotions', __('Discount vouchers with promotions'), on)"
                    />
                </SettingRow>
            </ViewSection>

            <ViewSection :title="__('Cash Vouchers and Points')" :scope="__('A cash voucher pays part of the bill. Choose whether that part earns points and counts toward Tiers.')" data-test="cash-points-section">
                <SettingRow :label="__('Earn Points on What Cash Vouchers Pay')" :desc="__('Off: points and Tier spend count only what the Member paid with their own money.')">
                    <SettingSwitch
                        :model-value="settings.points_on_cash_vouchers"
                        :name="__('Points on cash vouchers')"
                        data-test="points-on-cash-vouchers"
                        @update:model-value="(on: boolean) => setSwitch('points_on_cash_vouchers', __('Points on cash vouchers'), on)"
                    />
                </SettingRow>
            </ViewSection>

            <ViewSection :title="__('Cap Alerts')" :scope="__('Who is emailed when an Automation skips Members because a Voucher reached its cap. At most one email per Voucher per day.')" data-test="cap-alerts">
                <template #action>
                    <button type="button" class="page-btn page-btn--sec page-btn--sm" :aria-label="__('Edit Cap Alerts')" data-test="edit-cap-alerts" @click="edit">{{ __('Edit') }}</button>
                </template>
                <SettingRow :label="__('Alert Emails')" :desc="__('Up to :count addresses.', { count: maxAlertEmails })">
                    <span v-if="settings.alert_emails.length" class="min-w-0 break-words" data-test="alert-emails">{{ settings.alert_emails.join(', ') }}</span>
                    <span v-else class="vrow-notset" data-test="alert-emails">{{ __('Not set') }}</span>
                </SettingRow>
            </ViewSection>
        </div>

        <Dialog :open="editing" @update:open="(open: boolean) => !open && (editing = false)">
            <DialogContent class="sm:max-w-[480px]">
                <form class="grid gap-4" data-test="cap-alerts-form" @submit.prevent="save">
                    <DialogHeader>
                        <DialogTitle>{{ __('Edit Cap Alerts') }}</DialogTitle>
                        <DialogDescription>{{ __('At most one email per Voucher per day.') }}</DialogDescription>
                    </DialogHeader>

                    <FormField
                        v-for="(email, index) in form.alert_emails"
                        :key="index"
                        :label="__('Alert Email :n', { n: index + 1 })"
                        :for="`alert-email-${index}`"
                        optional
                        :error="emailError(index)"
                    >
                        <div class="email-row">
                            <input
                                :id="`alert-email-${index}`"
                                v-model="form.alert_emails[index]"
                                class="inp"
                                type="email"
                                maxlength="254"
                                autocomplete="off"
                                :placeholder="__('e.g. ops@yourbrand.com')"
                                :aria-invalid="!!emailError(index) || undefined"
                                :data-test="`alert-email-${index}`"
                            />
                            <button type="button" class="page-btn page-btn--sec page-btn--icon" :aria-label="__('Remove')" @click="form.alert_emails.splice(index, 1)">
                                <IconX :size="15" />
                            </button>
                        </div>
                    </FormField>
                    <p v-if="form.errors.alert_emails" class="fld-err" role="alert"><IconAlertCircle aria-hidden="true" />{{ form.errors.alert_emails }}</p>
                    <div v-if="form.alert_emails.length < maxAlertEmails">
                        <button type="button" class="page-btn page-btn--sec page-btn--sm" data-test="add-alert-email" @click="form.alert_emails.push('')">
                            <IconPlus :size="14" />{{ __('Add an email') }}
                        </button>
                    </div>

                    <div class="flex justify-end gap-2">
                        <button type="button" class="page-btn page-btn--sec" @click="editing = false">{{ __('Cancel') }}</button>
                        <button type="submit" class="page-btn" :disabled="form.processing" data-test="save-cap-alerts">{{ __('Save') }}</button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    </CdpLayout>
</template>
