<script setup lang="ts">
import { ExportPopover } from '@genie/ui/components/topbar';
import type { ExportText } from '@genie/ui/components/topbar';
import { usePageExport, WorkbookExportError } from '@genie/ui/lib/page-export';
import type { ExportFormat, ExportView } from '@genie/ui/lib/page-export';
import { usePage } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import { useDashboardFilters } from '@/composables/useDashboardFilters';
import { __ } from '@/i18n';
import { filtersHref } from '@/lib/dashboard-filters';

/**
 * Export (hi-fi v0.1 `.bz-ex`): the suite's ExportPopover from the top
 * bar's download button. This page only, as shown or at its default
 * filters, as a PDF, A4 pages cut between the cards (the default; HITL 2 b),
 * or as Excel, a sheet per card. The top bar shows it only on a page that
 * offers Export (TopbarActions).
 */
const props = defineProps<{
    pageTitle: string;
    /** The top bar's icon-button classes. */
    buttonClass: string;
}>();

const page = usePage();
const { defaultFilters } = useDashboardFilters();

const { isExporting, exportPage } = usePageExport({
    // The page at its default filters.
    defaultUrl: () =>
        filtersHref(page.url, defaultFilters.value, defaultFilters.value),
    failed: (error) => {
        toast.error('Unable to export page', {
            description:
                error instanceof WorkbookExportError
                    ? error.message
                    : 'Something went wrong while capturing the page.',
        });
    },
});

function run(choice: { view: ExportView; format: ExportFormat }) {
    void exportPage(props.pageTitle, choice);
}

const text: ExportText = {
    export: __('Export'),
    thisPageOnly: __('This page only'),
    view: __('View'),
    currentView: __('Current View'),
    defaultView: __('Default View'),
    defaultViewNote: __('Last 28 Days, no filters'),
    format: __('Format'),
    excel: __('Excel (.xlsx)'),
};
</script>

<template>
    <ExportPopover
        :text="text"
        :busy="isExporting"
        :button-class="buttonClass"
        @export="run"
    />
</template>
