import { toast } from '@genie/ui/components/sonner';
import { createDataSync } from '@genie/ui/lib/data-sync';
import type { SyncRun } from '@genie/ui/lib/data-sync';
import { xsrfToken } from '@/http';
import { __ } from '@/i18n';

/** A request the server refused, with its HTTP status. */
class SyncRequestError extends Error {
    constructor(public readonly status: number) {
        super(`Sync request failed: ${status}`);
    }
}

async function requestJson<T>(method: 'GET' | 'POST', url: string): Promise<T> {
    const response = await fetch(url, {
        method,
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': xsrfToken() },
        credentials: 'same-origin',
    });

    if (!response.ok) {
        throw new SyncRequestError(response.status);
    }

    return (await response.json()) as T;
}

/**
 * Sync Now (prototype v1.1 `wireSync`): queue the CDP's build in the data pipeline's runner (WarehouseSync), follow it,
 * and reload the page once the marts are rebuilt. The build covers every Tenant, so a build already queued or running
 * is followed rather than started again. The suite's `createDataSync` keeps the pill busy until the new figures show.
 */
export const useDataSync = createDataSync({
    start: async () => (await requestJson<{ run: SyncRun }>('POST', '/sync')).run,
    check: (runId) => requestJson('GET', `/sync/runs/${runId}`),
    status: (error) => (error instanceof SyncRequestError ? error.status : null),
    failed: () => {
        toast.error(__('Unable to refresh the data'), { description: __('The figures shown are from the last update.') });
    },
    translate: __,
});
