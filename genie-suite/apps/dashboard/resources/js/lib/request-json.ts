import { http } from '@inertiajs/vue3';

/**
 * A JSON request outside Inertia's page visits, through Inertia's own HTTP
 * client so it carries the session and CSRF token. For a panel or a poll that
 * must not reload the page under it.
 */
export async function requestJson<T>(
    method: 'get' | 'post',
    url: string,
    data?: Record<string, unknown>,
): Promise<T> {
    try {
        const response = await http.getClient().request({
            method,
            url,
            data,
            headers: { Accept: 'application/json' },
        });

        return JSON.parse(response.data) as T;
    } catch (error) {
        // Signed out (401) or the session expired (419): reload the page, which
        // sends the browser to sign in, as a page visit would.
        const status = responseStatus(error);

        if (status === 401 || status === 419) {
            window.location.reload();
        }

        throw error;
    }
}

/** A failed file request: its status, and the body's first message when it has one. */
export class FileRequestError extends Error {
    constructor(
        readonly status: number,
        message: string,
    ) {
        super(message);
    }
}

/**
 * A file to download (an export), fetched with the session as `requestJson`
 * sends it. Inertia's client reads every answer as text, which would garble
 * a binary file, so this goes through `fetch`.
 */
export async function requestFile(url: string): Promise<Blob> {
    const response = await fetch(url, {
        credentials: 'same-origin',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
    });

    if (response.status === 401 || response.status === 419) {
        window.location.reload();
    }

    if (!response.ok) {
        const message = responseMessage({
            response: { data: await response.text() },
        });

        throw new FileRequestError(
            response.status,
            message ?? `The request failed (${response.status}).`,
        );
    }

    return response.blob();
}

/** The HTTP status of a failed request, or null for a network error. */
export function responseStatus(error: unknown): number | null {
    if (error instanceof FileRequestError) {
        return error.status;
    }

    if (typeof error === 'object' && error !== null && 'response' in error) {
        return (error as { response: { status: number } }).response.status;
    }

    return null;
}

/** The first message of a failed request's JSON body, such as a validation error. */
export function responseMessage(error: unknown): string | null {
    if (typeof error !== 'object' || error === null || !('response' in error)) {
        return null;
    }

    const { data } = (error as { response: { data: unknown } }).response;

    try {
        const body = (typeof data === 'string' ? JSON.parse(data) : data) as {
            message?: unknown;
            errors?: Record<string, unknown>;
        };
        const first = Object.values(body.errors ?? {})[0];

        if (Array.isArray(first) && typeof first[0] === 'string') {
            return first[0];
        }

        return typeof body.message === 'string' ? body.message : null;
    } catch {
        return null;
    }
}
