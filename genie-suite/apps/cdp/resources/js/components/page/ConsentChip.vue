<script setup lang="ts">
import { computed } from 'vue';
import { __ } from '@/i18n';

/** A Member's marketing consent, in one word or three. */
export type ConsentStatus = 'consented' | 'do_not_market' | 'none' | 'anonymised';

/**
 * Marketing consent as a pill (v1.1 `consentChip`): Consented in the good ink; Do Not Direct Market, No Consent and a
 * closed account muted, since none of them can be sent a Campaign.
 */
const props = defineProps<{
    status: ConsentStatus;
}>();

const label = computed(
    () =>
        ({
            consented: __('Consented'),
            do_not_market: __('Do Not Direct Market'),
            none: __('No consent'),
            anonymised: __('Anonymised'),
        })[props.status],
);
</script>

<template>
    <span class="status-chip" :class="status === 'consented' ? 'status-chip--good' : 'status-chip--muted'" :data-consent="status">{{ label }}</span>
</template>
