<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import Dropdown from '@/components/form/Dropdown.vue';
import FormField from '@/components/form/FormField.vue';
import FormSection from '@/components/form/FormSection.vue';
import Panel from '@/components/page/Panel.vue';
import { __ } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import type { VoucherCodePlace } from '@/types/cdp';
import { useUnsaved } from '@/unsaved';
import { cleanCode, codePlaceLabel, MAX_CODES } from '@/vouchers';

/**
 * Add Voucher Codes (CDP prototype v1.1 `add-voucher-codes.html`, ADR-050): a new batch of unique single-use codes for
 * one place a promo Voucher is shared, so each can be told apart. Where it will be shared, how many codes (500 to begin
 * with), and their prefix, the Voucher's own or the Tenant's initials. The codes are made on Create Codes, and the
 * batch shows at the top of the Voucher's Code Batches. Leaving with changes asks first.
 */
const props = defineProps<{
    voucher: { id: number; name: string };
    places: VoucherCodePlace[];
    /** The prefix to begin with; null for none. */
    prefix: string | null;
}>();

const form = useForm({ place: 'instagram' as VoucherCodePlace, count: '500' as string | number, prefix: props.prefix ?? '' });
const back = computed(() => `/vouchers/${props.voucher.id}?tab=codes`);
const placeOptions = computed(() => props.places.map((place) => ({ value: place, label: codePlaceLabel(place) })));

// A prefix is typed in capitals, anything other than letters and numbers dropped (v1.1's `cleanCode`).
watch(
    () => form.prefix,
    (typed) => (form.prefix = cleanCode(typed).slice(0, 6)),
);

useUnsaved(() => form.isDirty);

function submit(): void {
    form.post(`/vouchers/${props.voucher.id}/codes`, { preserveScroll: true });
}
</script>

<template>
    <!-- v1.1's page title in the top bar, with Back to the Voucher by its name (`add-voucher-codes.html:14`, its own
         `a.crumb.back`, which v1.1's top bar turns into the back chevron). -->
    <CdpLayout :title="__('Add Voucher Codes')" :back-href="back" :back-label="__('Back to :name', { name: voucher.name })">
        <Panel
            :title="__('New batch of codes')"
            :description="__('One batch per place the voucher is shared, so each can be told apart')"
            panel-class="list-card form-card max-w-[860px]"
            data-test="codes-form"
        >
            <form novalidate @submit.prevent="submit">
                <FormSection :title="__('Where it will be shared')" :description="__('The place these codes will be shared.')">
                    <FormField :label="__('Where it will be shared')" for="place" :error="form.errors.place">
                        <!-- v1.1's widths: the place at w-m (290px), the count and prefix at w-s (176px), each no wider than the card. -->
                        <div class="w-full max-w-[290px]">
                            <Dropdown id="place" v-model="form.place" :options="placeOptions" :aria-label="__('Where it will be shared')" test-id="codes-place" />
                        </div>
                    </FormField>
                </FormSection>
                <FormSection :title="__('Number of codes')" :description="__('A whole number from 1 to 100,000.')">
                    <FormField :label="__('How many codes')" for="count" :error="form.errors.count">
                        <input
                            id="count"
                            v-model="form.count"
                            class="inp max-w-[176px]"
                            type="number"
                            min="1"
                            :max="MAX_CODES"
                            step="1"
                            :aria-invalid="!!form.errors.count || undefined"
                            data-test="codes-count"
                        />
                    </FormField>
                </FormSection>
                <FormSection :title="__('Code prefix')" :description="__('Letters or numbers, up to 6, at the start of every code in the batch.')">
                    <FormField :label="__('Prefix')" for="prefix" optional :error="form.errors.prefix">
                        <input
                            id="prefix"
                            v-model="form.prefix"
                            class="inp max-w-[176px] uppercase"
                            maxlength="6"
                            autocomplete="off"
                            :aria-invalid="!!form.errors.prefix || undefined"
                            data-test="codes-prefix"
                        />
                    </FormField>
                </FormSection>
                <div class="card-f">
                    <div class="card-f-r">
                        <Link :href="back" class="page-btn page-btn--sec page-btn--sm" data-test="cancel">{{ __('Cancel') }}</Link>
                        <button type="submit" class="page-btn page-btn--sm" :disabled="form.processing" data-test="create-codes">{{ __('Create Codes') }}</button>
                    </div>
                </div>
            </form>
        </Panel>
    </CdpLayout>
</template>
