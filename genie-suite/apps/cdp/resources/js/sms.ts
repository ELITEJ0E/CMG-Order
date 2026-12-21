import type { SmsComposer } from '@/types/cdp';

export type ComposedSms = {
    text: string;
    length: number;
    /** The SMS it is billed as, the opt-out link included. */
    parts: number;
    perPart: number;
    maxParts: number;
    /** The characters an English SMS cannot hold (Chinese, emoji, accented letters, curly quotes), each once. */
    nonEnglish: string[];
    /** What Malaysian networks block an SMS for (prototype v1.1): a link or a phone number in staff's text. */
    blocked: 'link' | 'phone' | null;
    fits: boolean;
    /** English, nothing blocked, and within the parts: what the server accepts. */
    sendable: boolean;
};

const LINK = /(https?:\/\/|www\.)\S+|\b[a-z0-9-]+\.(com|my|net|org|io|co|app|link|ly|asia)(\.[a-z]{2})?\b/i;
const NUMBER_RUN = /\+?\d[\d\s-]{7,}\d/g;

function escape(text: string): string {
    return text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

/**
 * Staff's text without the head, which is added for them (App\Broadcasting\BroadcastText::body): a text written with
 * `RM0` or the brand first keeps neither.
 */
export function smsBody(body: string, brand: string): string {
    const brands = ['{brand}', brand.trim()].filter((one) => one !== '').map(escape).join('|');

    return body
        .replace(/\r\n?/g, '\n')
        .trim()
        .replace(new RegExp(`^(RM0(\\.0+)?\\s*)?((${brands})\\s*:\\s*)?`, 'i'), '')
        .trim();
}

/** Why Malaysian networks would block staff's text, if they would. */
export function smsBlocked(body: string): ComposedSms['blocked'] {
    if (LINK.test(body)) {
        return 'link';
    }

    return (body.match(NUMBER_RUN) ?? []).some((run) => run.replace(/\D/g, '').length >= 9) ? 'phone' : null;
}

/**
 * A text as it will be sent, counted the way the server counts it (App\Broadcasting\BroadcastText): `RM0 {brand}: `
 * first, the Member's opt-out link last, its code a sample of the same length (slice 9d), in English only (D15) and in
 * at most `maxParts` parts (K2c). Blanks such as {{first_name}} are counted as written.
 */
export function composeSms(body: string, composer: SmsComposer): ComposedSms {
    const own = smsBody(body, composer.brand).replaceAll('{brand}', composer.brand);
    const text = `${composer.head}${own}${composer.optOut}`;
    const nonEnglish = [...new Set(text.match(/[^\x20-\x7E\n]/gu) ?? [])];
    const parts = Math.max(1, Math.ceil(text.length / composer.perPart));
    const fits = parts <= composer.maxParts;
    const blocked = smsBlocked(own);

    return {
        text,
        length: text.length,
        parts,
        perPart: composer.perPart,
        maxParts: composer.maxParts,
        nonEnglish,
        blocked,
        fits,
        sendable: fits && nonEnglish.length === 0 && blocked === null,
    };
}
