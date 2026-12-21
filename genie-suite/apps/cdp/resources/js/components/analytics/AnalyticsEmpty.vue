<script setup lang="ts">
import { Alert, AlertDescription } from '@genie/ui/components/alert';
import { PanelEmpty } from '@genie/ui/components/panel';
import { IconAlertTriangle } from '@tabler/icons-vue';
import { __ } from '@/i18n';

/** Why a customer analytics page has nothing to show: the warehouse can't be read, or there's no order yet (slice 12, D12). */
defineProps<{ unavailable: boolean }>();
</script>

<template>
    <Alert v-if="unavailable" variant="destructive" data-test="analytics-unavailable">
        <IconAlertTriangle />
        <AlertDescription>{{ __('The customer facts can\'t be read right now. Try again in a few minutes.') }}</AlertDescription>
    </Alert>
    <PanelEmpty
        v-else
        :title="__('Nothing to show yet')"
        :message="__('The analytics start from the first order the CDP records, after the next nightly update.')"
        data-test="analytics-empty"
    />
</template>
