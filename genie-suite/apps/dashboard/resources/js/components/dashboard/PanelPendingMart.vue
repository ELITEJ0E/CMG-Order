<script setup lang="ts">
import { PanelEmpty } from '@/components/panel';

defineProps<{
    /** The mart this panel waits for; shown until the mart lands. */
    missingMart?: string;
}>();
</script>

<template>
    <PanelEmpty
        title="Data not available"
        message="Live data for this panel is not wired yet."
    >
        <p v-if="missingMart" class="midfi-empty-mart">
            Missing mart: {{ missingMart }}
        </p>
    </PanelEmpty>
</template>
