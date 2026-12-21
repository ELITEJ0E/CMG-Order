/**
 * The detail slide-in a page's URL names (hi-fi v0.1, Side panels):
 * `?preview=outlet:<id>` or `?preview=item:<code>`. The slide-in lives in the URL
 * of the page under it, so a reload or a shared link opens it again and Back
 * closes it. The server resolves it (`DetailPreviews`).
 */
export type DetailKind = 'outlet' | 'item';

export interface DetailTarget {
    kind: DetailKind;
    key: string;
}

const PREVIEW_KEY = 'preview';
const KINDS: readonly DetailKind[] = ['outlet', 'item'];

function split(url: string): [string, string[]] {
    const [path = '/', query = ''] = url.split('?');

    return [path, query.split('&').filter((pair) => pair !== '')];
}

function keyOf(pair: string): string {
    return decodeURIComponent(pair.split('=')[0]);
}

/**
 * The URL with `target`'s slide-in open, or with none when null. The rest
 * of the query stays as written, so `outlets=1,2` keeps its commas.
 */
export function withPreview(url: string, target: DetailTarget | null): string {
    const [path, pairs] = split(url);
    const kept = pairs.filter((pair) => keyOf(pair) !== PREVIEW_KEY);

    if (target) {
        kept.push(
            `${PREVIEW_KEY}=${encodeURIComponent(`${target.kind}:${target.key}`)}`,
        );
    }

    return kept.length === 0 ? path : `${path}?${kept.join('&')}`;
}

/** The slide-in the URL names, or null when it names none that can be. */
export function previewTarget(url: string): DetailTarget | null {
    const pair = split(url)[1].find((each) => keyOf(each) === PREVIEW_KEY);
    const value = decodeURIComponent(pair?.split('=')[1] ?? '');
    const at = value.indexOf(':');
    const kind = value.slice(0, at) as DetailKind;
    const key = value.slice(at + 1);

    return at > 0 && key !== '' && KINDS.includes(kind) ? { kind, key } : null;
}
