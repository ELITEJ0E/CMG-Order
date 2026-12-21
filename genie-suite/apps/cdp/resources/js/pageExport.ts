import { toast } from '@genie/ui/components/sonner';
import { configureWorkbookExport, usePageExport, WorkbookExportError } from '@genie/ui/lib/page-export';
import type { WorkbookExportState } from '@genie/ui/lib/page-export';
import { usePage } from '@inertiajs/vue3';
import type { InjectionKey, Ref } from 'vue';
import { xsrfToken } from '@/http';
import { __ } from '@/i18n';

/**
 * The top bar's Export (CDP prototype v1.1 `wireExport`; the suite's `@genie/ui/lib/page-export`, shared with the
 * Dashboard): the page as a PDF, its export root captured and cut across A4 pages, or as Excel, a sheet per card the
 * page shows, written by WorkbookExportController on the `exports` queue. As shown, or at the Default View: the page's
 * bare path, the default period (`defaultPeriodDays`) with no filters. Anyone signed in may export, but a page that lists Members' personal
 * details needs Export Members (HITL 110): the top bar shows Export from the shared `mayExport`, and the server refuses
 * the workbook from the page's route.
 */

/** A request the server refused, with its HTTP status. */
class ExportRequestError extends Error {
    constructor(public readonly status: number) {
        super(`Export request failed: ${status}`);
    }
}

async function request(method: 'GET' | 'POST', url: string, body?: unknown): Promise<Response> {
    const response = await fetch(url, {
        method,
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrfToken(),
            ...(body === undefined ? {} : { 'Content-Type': 'application/json' }),
        },
        credentials: 'same-origin',
        body: body === undefined ? undefined : JSON.stringify(body),
    });

    // Signed out, or the session expired: reload, which sends the browser to sign in.
    if (response.status === 401 || response.status === 419) {
        window.location.reload();
    }

    if (!response.ok) {
        throw new ExportRequestError(response.status);
    }

    return response;
}

async function exportState(method: 'GET' | 'POST', url: string, body?: unknown): Promise<WorkbookExportState> {
    return ((await (await request(method, url, body)).json()) as { export: WorkbookExportState }).export;
}

/** Set once as the app starts (`app.ts`). */
export function configureCdpExport(): void {
    configureWorkbookExport({
        // The page's path, whose route the server resolves to decide who may export it (HITL 110, PageExportAccess).
        start: (page, body) => exportState('POST', '/export/workbook', { ...body, page: page.path }),
        check: (id) => exportState('GET', `/export/workbook/${encodeURIComponent(id)}`),
        download: async (id) => (await request('GET', `/export/workbook/${encodeURIComponent(id)}/file`)).blob(),
    });
}

/** The page's export, its Default View being its bare path. */
export function useCdpPageExport() {
    const page = usePage();

    return usePageExport({
        defaultUrl: () => page.url.split('?')[0],
        failed: (error) => {
            toast.error(__('Unable to export the page'), {
                description: error instanceof WorkbookExportError ? error.message : __('Something went wrong while capturing the page.'),
            });
        },
    });
}

/** The page's title, for a list's sheet when no titled card holds it (CdpLayout provides it). */
export const pageTitleKey: InjectionKey<Readonly<Ref<string>>> = Symbol('pageTitle');
