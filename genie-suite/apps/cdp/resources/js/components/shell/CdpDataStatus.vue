<script setup lang="ts">
import { DataStatusPill } from '@genie/ui/components/topbar';
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { __, formatDate } from '@/i18n';
import { useDataSync } from '@/sync';
import type { SharedProps } from '@/types/cdp';

/**
 * The data status in the top bar (prototype v1.1 `.tb-ds`, `wireSync`; the suite's DataStatusPill): when dbt last built
 * the CDP's figures, "Syncing…" while a build runs, and Sync at its right end. Data Status holds the last build, to the
 * second, the last Closed Day the figures run to, and Sync Now. No Missing Data: the CDP has no source for outlets that
 * have not reported. The words give way to the dot under 1280px and beside the notifications; under 560px the pill is
 * left out (CdpTopbar).
 */
defineProps<{
    /** The notifications are open beside the page: the words give way to the dot. */
    compact?: boolean;
}>();

const page = usePage<SharedProps>();
const { updatedLabel, syncedLabel, isSyncing, sync } = useDataSync();

const asOf = computed(() => (page.props.sync?.asOf ? __('Figures as of :day', { day: formatDate(page.props.sync.asOf) }) : null));

const text = computed(() => {
    const updated = __('Updated :time', { time: updatedLabel.value });

    return {
        words: isSyncing.value ? __('Syncing…') : updated,
        label: isSyncing.value ? __('Data Status, syncing') : __('Data Status, updated :time', { time: updatedLabel.value }),
        hint: isSyncing.value ? __('Syncing…') : asOf.value ? `${updated}. ${asOf.value}` : updated,
        title: __('Data Status'),
        lastSynced: __('Last synced'),
        synced: syncedLabel.value ?? __('Not synced yet'),
        syncNow: __('Sync Now'),
        syncing: __('Syncing…'),
        syncHint: __('Sync now'),
        syncLabel: __('Sync the data, last updated :time', { time: updatedLabel.value }),
    };
});
</script>

<template>
    <DataStatusPill
        :text="text"
        :syncing="isSyncing"
        :synced-note="asOf"
        :words-class="['max-[1279px]:sr-only', compact && 'sr-only']"
        popover-class="w-[min(298px,calc(100vw-32px))]"
        data-test="data-status"
        @sync="sync"
    />
</template>
