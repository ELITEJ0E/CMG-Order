<script setup lang="ts">
import { Card } from '@genie/ui/components/card';
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import SetupList from '@/components/setup/SetupList.vue';
import { __ } from '@/i18n';
import CdpLayout from '@/layouts/CdpLayout.vue';
import type { SharedProps } from '@/types/cdp';

/**
 * The Setup Guide (CDP hi-fi `setup.html`), under Home: the same steps as the top bar's Setup popover, on a page of
 * their own, which stays reachable once every step is done.
 */
const page = usePage<SharedProps>();

const steps = computed(() => page.props.setup ?? []);
</script>

<template>
    <CdpLayout :title="__('Setup Guide')" back-href="/">
        <Card class="midfi-surface setup-page" data-test="setup-page">
            <SetupList :steps="steps" :title="__('Setup progress')" />
        </Card>
    </CdpLayout>
</template>
