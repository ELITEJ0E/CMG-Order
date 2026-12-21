<script setup lang="ts">
import { ExportPopover } from '@genie/ui/components/topbar';
import type { ExportText } from '@genie/ui/components/topbar';
import type { ExportFormat, ExportView } from '@genie/ui/lib/page-export';
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { __ } from '@/i18n';
import { useCdpPageExport } from '@/pageExport';
import type { SharedProps } from '@/types/cdp';

/**
 * Export in the top bar (CDP prototype v1.1 `.exbtn`, `wireExport`): a 28px download icon after the bell, opening the
 * suite's Export popover: this page only, as shown or at its Default View (the CDP's default period with no filters: `defaultPeriodDays`, HITL 111), as a PDF
 * or as Excel. Shown on a page that has something to export (CdpTopbar), at every width, a phone's too (v1.1 at 390).
 */
const props = defineProps<{
    /** The page's title, already translated: the file's name. */
    title: string;
}>();

const page = usePage<SharedProps>();
const { isExporting, exportPage } = useCdpPageExport();

const text = computed<ExportText>(() => ({
    export: __('Export'),
    thisPageOnly: __('This page only'),
    view: __('View'),
    currentView: __('Current View'),
    defaultView: __('Default View'),
    defaultViewNote: __('Last :days days, no filters', { days: page.props.defaultPeriodDays }),
    format: __('Format'),
    excel: __('Excel (.xlsx)'),
}));

function run(choice: { view: ExportView; format: ExportFormat }): void {
    void exportPage(props.title, choice);
}
</script>

<template>
    <ExportPopover
        :text="text"
        :busy="isExporting"
        button-class="export-btn grid size-7 shrink-0 place-items-center rounded-(--r-chip) text-(--ink2) transition-colors hover:bg-(--accent-soft) hover:text-(--ink) focus-visible:outline-2 focus-visible:outline-(--beely-blue) disabled:cursor-default disabled:opacity-60"
        icon-class="size-[18px]"
        @export="run"
    />
</template>
