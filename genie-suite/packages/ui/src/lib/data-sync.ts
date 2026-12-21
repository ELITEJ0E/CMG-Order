import { router, usePage } from '@inertiajs/vue3';
import { computed, readonly, ref } from 'vue';
import type { ComputedRef, DeepReadonly, Ref } from 'vue';
import { agoText, momentText } from './date-text';
import type { Translate } from './date-text';

/**
 * Sync, as every app's data status pill offers it (hi-fi v1.2; CDP prototype v1.1 `wireSync`): a run of the data
 * pipeline's runner refreshes the app's data, and the pill says when that last happened. Sync stays busy while the run
 * goes and until the page reloads with the new figures. A run already queued or running (another person's, or the
 * nightly one) is followed rather than started twice. The app's server shares `sync` (`SyncState`) with every page and
 * answers the two requests the app passes in.
 */

/** A run's status in the data pipeline's queue (data-pipeline/runner/). */
export type SyncRunStatus = 'queued' | 'running' | 'succeeded' | 'failed';

export type SyncRun = {
    id: number;
    status: SyncRunStatus;
    /** The step running, or the one the run failed at. */
    step: string | null;
};

/** The `sync` shared prop: when the data was last refreshed, and the run in progress. */
export type SyncState = {
    refreshedAt: string | null;
    run: SyncRun | null;
};

export interface DataSyncOptions {
    /** Starts a Sync, or answers with the run already queued or running. */
    start: () => Promise<SyncRun>;
    /** A run's state, and when the data was last refreshed. */
    check: (runId: number) => Promise<{ run: SyncRun; refreshedAt: string | null }>;
    /** A failed request's HTTP status, or null for a network error. */
    status: (error: unknown) => number | null;
    /** Tells the person the Sync failed; the page stays as it was. */
    failed: () => void;
    /** The app's `__`, for "2 minutes ago". */
    translate: Translate;
    /** How often a run is checked. */
    pollMs?: number;
}

export interface DataSync {
    /** How long ago the data was refreshed: "2 minutes ago", or a dash before the first. */
    updatedLabel: ComputedRef<string>;
    /** The moment of the last refresh, to the second, or null before the first. */
    syncedLabel: ComputedRef<string | null>;
    /** When the data was last refreshed. */
    refreshedAt: DeepReadonly<Ref<Date | null>>;
    isSyncing: DeepReadonly<ComputedRef<boolean>>;
    sync: () => Promise<void>;
}

/** The clock "2 minutes ago" is read against ticks this often while a page shows it. */
const TICK_MS = 30_000;

/**
 * One app's Sync: call once, in a module, and export what it returns as the app's `useDataSync`. Every caller shares
 * the same state, so the pill and a page reading `refreshedAt` agree.
 */
export function createDataSync(options: DataSyncOptions): () => DataSync {
    const pollMs = options.pollMs ?? 2000;
    const refreshedAt = ref<Date | null>(null);
    const starting = ref(false);
    const followedRunId = ref<number | null>(null);
    const reloading = ref(false);
    const isSyncing = computed(() => starting.value || followedRunId.value !== null || reloading.value);

    // Partial reloads keep the last `sync` prop, so a finished run can come back.
    let lastSettledRunId = 0;
    let listening = false;

    function noteRefreshedAt(value: string | null) {
        if (value === null) {
            return;
        }

        const at = new Date(value);

        if (refreshedAt.value === null || at > refreshedAt.value) {
            refreshedAt.value = at;
        }
    }

    function applyShared(state: SyncState | null | undefined) {
        if (!state) {
            return;
        }

        noteRefreshedAt(state.refreshedAt);

        if (state.run && state.run.id > lastSettledRunId && !starting.value && followedRunId.value === null) {
            follow(state.run.id);
        }
    }

    function listen() {
        if (listening || typeof window === 'undefined') {
            return;
        }

        listening = true;
        applyShared(usePage<{ sync?: SyncState | null }>().props.sync);
        router.on('success', (event) => {
            applyShared((event.detail.page.props as { sync?: SyncState | null }).sync);
        });
    }

    // Keeps the page as it was rather than opening Inertia's error view.
    function failed(): false {
        options.failed();

        return false;
    }

    function follow(runId: number) {
        if (followedRunId.value === runId) {
            return;
        }

        followedRunId.value = runId;
        schedulePoll(runId);
    }

    function settle(runId: number) {
        lastSettledRunId = Math.max(lastSettledRunId, runId);
        followedRunId.value = null;
    }

    function schedulePoll(runId: number) {
        window.setTimeout(() => void poll(runId), pollMs);
    }

    async function poll(runId: number) {
        if (followedRunId.value !== runId) {
            return;
        }

        let state: { run: SyncRun; refreshedAt: string | null };

        try {
            state = await options.check(runId);
        } catch (error) {
            const status = options.status(error);

            if (status !== null && status < 500) {
                settle(runId);
                failed();

                return;
            }

            // The run keeps going on the server through a network or server blip.
            schedulePoll(runId);

            return;
        }

        if (state.run.status === 'succeeded') {
            noteRefreshedAt(state.refreshedAt);
            reloading.value = true;
            settle(runId);
            router.reload({
                onFinish: () => {
                    reloading.value = false;
                },
                onHttpException: failed,
                onNetworkError: failed,
            });
        } else if (state.run.status === 'failed') {
            settle(runId);
            failed();
        } else {
            schedulePoll(runId);
        }
    }

    async function sync() {
        if (isSyncing.value) {
            return;
        }

        starting.value = true;

        try {
            follow((await options.start()).id);
        } catch {
            failed();
        } finally {
            starting.value = false;
        }
    }

    const now = ref(new Date());
    let ticking = false;

    function tick() {
        if (ticking || typeof window === 'undefined') {
            return;
        }

        ticking = true;
        window.setInterval(() => {
            now.value = new Date();
        }, TICK_MS);
    }

    const updatedLabel = computed(() => (refreshedAt.value === null ? '—' : agoText(refreshedAt.value, now.value, options.translate)));
    const syncedLabel = computed(() => (refreshedAt.value === null ? null : momentText(refreshedAt.value)));

    return function useDataSync(): DataSync {
        listen();
        tick();

        return {
            updatedLabel,
            syncedLabel,
            refreshedAt: readonly(refreshedAt),
            isSyncing: readonly(isSyncing),
            sync,
        };
    };
}
