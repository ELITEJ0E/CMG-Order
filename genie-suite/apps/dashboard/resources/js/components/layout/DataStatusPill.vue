<script setup lang="ts">
import {
    DataStatusLine,
    DataStatusNote,
    DataStatusPill,
    DataStatusSection,
} from '@genie/ui/components/topbar';
import { computed } from 'vue';
import { useDataSync } from '@/composables/useDataSync';
import { __ } from '@/i18n';

/**
 * The data status in the top bar (hi-fi v0.1 `.u1-ds`; the suite's
 * DataStatusPill): when the figures were last refreshed, and Sync at its
 * right end. The pill opens Data Status: the last sync with Sync Now, and
 * Missing Data, which has no source yet (see the handoff's open decisions).
 * Under 640px only the dot and Sync show.
 */
const { updatedLabel, syncedLabel, isSyncing, sync } = useDataSync();

const text = computed(() => ({
    words: __('Updated :time', { time: updatedLabel.value }),
    label: __('Data Status, updated :time', { time: updatedLabel.value }),
    hint: __('Data Status'),
    title: __('Data Status'),
    lastSynced: __('Last synced'),
    synced: syncedLabel.value ?? __('Not synced yet'),
    syncNow: __('Sync Now'),
    syncing: __('Syncing…'),
    syncHint: __('Sync now'),
    syncLabel: __('Sync the data, last updated :time', {
        time: updatedLabel.value,
    }),
}));
</script>

<template>
    <DataStatusPill :text="text" :syncing="isSyncing" @sync="sync">
        <DataStatusSection :heading="__('Missing Data')">
            <p :class="DataStatusLine">{{ __('Not tracked yet') }}</p>
            <p :class="DataStatusNote">
                {{ __('Outlets with days not reported will be listed here.') }}
            </p>
        </DataStatusSection>
    </DataStatusPill>
</template>
