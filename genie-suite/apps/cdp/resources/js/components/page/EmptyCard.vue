<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Panel from './Panel.vue';

/**
 * A page with nothing in it yet, a new merchant's (CDP hi-fi v1.0 `shell.js` `emptyCard`): in place of the page's
 * cards, one card saying what fills it in, and the button that starts it when staff may.
 */
defineProps<{
    /** What there is none of yet: "No vouchers yet". */
    title: string;
    /** What fills the page in. */
    line: string;
    /** The button that makes the first one, when staff may. */
    action?: { label: string; href: string } | null;
}>();
</script>

<template>
    <Panel panel-class="list-card">
        <div class="empty-card">
            <b>{{ title }}</b>
            <p>{{ line }}</p>
            <Link v-if="action" :href="action.href" class="page-btn page-btn--sm">{{ action.label }}</Link>
        </div>
    </Panel>
</template>
