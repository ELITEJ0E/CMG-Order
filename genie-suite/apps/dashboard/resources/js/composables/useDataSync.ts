import { createDataSync } from '@genie/ui/lib/data-sync';
import type { SyncRun } from '@genie/ui/lib/data-sync';
import { toast } from 'vue-sonner';
import { __ } from '@/i18n';
import { requestJson, responseStatus } from '@/lib/request-json';

/**
 * Sync: refresh the Tenant's data (every source ingest, then today's
 * figures), and when it was last refreshed. The data pipeline's runner runs
 * the Sync (SyncController); the suite's `createDataSync` follows it, stays
 * busy until the page reloads with the new figures, and follows a Sync
 * already running for the Tenant (another user's, or the nightly one) rather
 * than starting it twice.
 */
export const useDataSync = createDataSync({
    start: async () =>
        (await requestJson<{ run: SyncRun }>('post', '/sync')).run,
    check: (runId) => requestJson('get', `/sync/runs/${runId}`),
    status: responseStatus,
    failed: () => {
        toast.error(__('Unable to refresh the data'), {
            description: __('The figures shown are from the last update.'),
        });
    },
    translate: __,
});
