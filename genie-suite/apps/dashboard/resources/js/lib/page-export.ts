import { configureWorkbookExport } from '@genie/ui/lib/page-export';
import type { WorkbookExportState } from '@genie/ui/lib/page-export';
import {
    download as workbookDownload,
    show as workbookShow,
    store as workbookStore,
} from '@/actions/App/Http/Controllers/WorkbookExportController';
import { requestFile, requestJson } from '@/lib/request-json';

/**
 * The Dashboard's answers to the page export's workbook requests
 * (`@genie/ui/lib/page-export`): WorkbookExportController writes the
 * workbook on the `exports` queue, under the page's filters, which name the
 * Tenant. Set once as the app starts (`app.ts`).
 */
export function configureDashboardExport(): void {
    configureWorkbookExport({
        start: async (page, body) =>
            (
                await requestJson<{ export: WorkbookExportState }>(
                    'post',
                    `${workbookStore.url()}${page.search}`,
                    { ...body },
                )
            ).export,
        check: async (id) =>
            (
                await requestJson<{ export: WorkbookExportState }>(
                    'get',
                    workbookShow.url(id),
                )
            ).export,
        download: (id) => requestFile(workbookDownload.url(id)),
    });
}
