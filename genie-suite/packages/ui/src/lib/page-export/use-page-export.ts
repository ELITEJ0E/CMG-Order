import { usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import { captureInFrame } from './export-frame';
import { EXPORT_ROOT_SELECTOR, captureWhenLoaded, saveFile } from './page-capture';
import type { ExportFormat } from './page-capture';

/** The page as shown, or at its defaults (its Default View). */
export type ExportView = 'current' | 'default';

export interface PageExportOptions {
    /** The page's Default View: its address with no filters, the Dashboard's at its default filters, the CDP's bare path. */
    defaultUrl: () => string;
    /** Tells the person the export failed; the page stays as it was. */
    failed: (error: unknown) => void;
}

/**
 * The page export (the top bar's Export; CDP prototype v1.1 `wireExport`): this page as a PDF or as Excel, as shown or
 * at its Default View. As shown is captured in the tab; the Default View loads in a hidden frame and is captured there
 * (`export-frame.ts`), so the tab never leaves the filters it is on.
 */
export function usePageExport({ defaultUrl, failed }: PageExportOptions) {
    const isExporting = ref(false);
    const page = usePage();

    async function exportPage(title = 'page-export', { format = 'pdf', view = 'current' }: { format?: ExportFormat; view?: ExportView } = {}) {
        if (isExporting.value) {
            return;
        }

        isExporting.value = true;
        const atDefault = defaultUrl();

        try {
            if (view === 'default' && atDefault !== page.url) {
                saveFile(await captureInFrame(atDefault, title, format));

                return;
            }

            const root = document.querySelector(EXPORT_ROOT_SELECTOR);

            if (!(root instanceof HTMLElement)) {
                throw new Error('Export target was not found.');
            }

            saveFile(await captureWhenLoaded(root, title, format));
        } catch (error) {
            console.error('Page export failed', error);
            failed(error);
        } finally {
            isExporting.value = false;
        }
    }

    return { isExporting, exportPage };
}
