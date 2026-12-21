<script setup lang="ts">
import SettingRow from '@/components/settings/SettingRow.vue';
import ViewSection from '@/components/settings/ViewSection.vue';
import { __ } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';

/**
 * Settings ▸ Products (CDP prototype v1.1 `settings-products.html`, HITL 3 group D, D1; SH-20): the Beely products
 * this business has, as one view section with its scope line and no page line under the title. The POS and the mini
 * program come with the CDP; the Mobile App is an entitlement Genie sets on the Tenant's Keycloak Organization
 * (ADR-047), so the prototype's switch is a line saying Genie manages it. A product that is off is left out of every page.
 */
type ProductKey = 'pos' | 'mini_program' | 'mobile_app';

defineProps<{
    products: { key: ProductKey; included: boolean; on: boolean }[];
}>();

const labels: Record<ProductKey, { name: string; line: string }> = {
    pos: { name: __('POS'), line: __('Counter orders, and Members looked up by QR code or mobile number.') },
    mini_program: { name: __('Mini Program'), line: __('Ordering at the table and online, sign-up, and points-to-cash.') },
    mobile_app: { name: __('Mobile App'), line: __('Vouchers and points-to-voucher, referrals, banners and pop-ups, and app push messages.') },
};
</script>

<template>
    <CdpLayout :title="__('Products')">
        <div class="vstack">
            <ViewSection :title="__('Beely Products')" :scope="__('A product that is off is left out of every page, menu and list.')" data-test="products-card">
                <SettingRow v-for="product in products" :key="product.key" :label="labels[product.key].name" :desc="labels[product.key].line" :data-test="`product-${product.key}`">
                    <template v-if="!product.included" #desc>
                        <div class="mac-row-d" data-test="managed-by-genie">{{ __('Managed by Genie') }}</div>
                    </template>
                    <span v-if="product.included" class="text-(--ink2)">{{ __('Included') }}</span>
                    <span v-else class="status-chip" :class="product.on ? 'status-chip--good' : 'status-chip--muted'" data-test="product-state">
                        {{ product.on ? __('On') : __('Off') }}
                    </span>
                </SettingRow>
            </ViewSection>
        </div>
    </CdpLayout>
</template>
