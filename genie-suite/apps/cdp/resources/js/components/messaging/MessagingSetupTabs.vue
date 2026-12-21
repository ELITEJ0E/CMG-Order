<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { __ } from '@/i18n';

/**
 * Messaging Setup's four tabs (CDP prototype v1.1 `msg-setup.js`, K4), in one pinned white bar under the top bar. Each
 * tab is its own page; switching replaces the address, as a record's tabs do, so Back leaves Messaging Setup.
 */
const page = usePage();
const path = computed(() => page.url.split('?')[0]);

const tabs = computed(() => [
    { href: '/messaging/templates', label: __('WhatsApp Templates') },
    { href: '/messaging/rules', label: __('Messaging Rules') },
    { href: '/messaging/credits', label: __('Message Credits') },
    { href: '/messaging/test-phones', label: __('Test Phones') },
]);
</script>

<template>
    <nav class="ms-tabs" :aria-label="__('Messaging Setup')" data-test="messaging-setup-tabs">
        <Link
            v-for="tab in tabs"
            :key="tab.href"
            :href="tab.href"
            replace
            :aria-current="path.startsWith(tab.href) ? 'page' : undefined"
            :data-test="`messaging-tab-${tab.href.split('/').pop()}`"
        >
            {{ tab.label }}
        </Link>
    </nav>
</template>
