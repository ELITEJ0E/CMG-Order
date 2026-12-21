import { __, formatNumber } from '@/i18n';

/**
 * WhatsApp templates on the staff pages (CDP prototype v1.1 `wa-model.js`, K4): what a template says, where it stands
 * with Meta, Meta's checks as staff read them while they write (the server's `TemplateChecks`, which a save applies),
 * and the text as WhatsApp shows it: *bold*, _italic_, ~strike~, and each blank filled or marked.
 */
export type TemplateStatus = 'draft' | 'waiting' | 'approved' | 'rejected';
export type TemplateCategory = 'marketing' | 'utility';
export type HeaderType = 'none' | 'text' | 'image';
export type ButtonKind = 'voucher' | 'url' | 'call' | 'optout';

export type TemplateButton = { kind: ButtonKind; text: string; url?: string | null; phone?: string | null };

export type TemplateContent = {
    header_type: HeaderType;
    header_text: string | null;
    header_image: string | null;
    header_image_url: string | null;
    body: string;
    footer: string | null;
    buttons: TemplateButton[];
    examples: Record<string, string>;
};

/** One line of a template's review log, newest first. */
export type ReviewEvent = {
    kind: 'draft' | 'submitted' | 'resubmitted' | 'approved' | 'rejected' | 'starter';
    on: string;
    by: string | null;
    category: TemplateCategory;
    note: string | null;
};

export type TemplateRow = {
    id: number;
    name: string;
    metaName: string;
    language: string;
    category: TemplateCategory;
    status: TemplateStatus;
    from: 'starter' | 'tenant';
    updatedOn: string;
    /** Campaigns keep sending the approved version while Meta reviews a change. */
    live: boolean;
    rejection: string | null;
    content: TemplateContent;
    log: ReviewEvent[];
};

/** A blank a template may hold, and the example Meta is shown for it. */
export type Blank = { key: string; label: string; example: string };

export type TemplateLimits = { name: number; header: number; body: number; footer: number; buttons: number; buttonText: number; imageKb: number };

/** One of Meta's checks, by the field it is about: name, category, header, body, footer, buttons.N. */
export type Problem = { field: string; message: string };

// Labels for the codes the server sends. Call these during render, like __().

export function templateStatusLabel(status: TemplateStatus): string {
    return { draft: __('Draft'), waiting: __('Waiting'), approved: __('Approved'), rejected: __('Rejected') }[status];
}

export function templateStatusTone(status: TemplateStatus): string {
    return { draft: 'status-chip--muted', waiting: 'status-chip--warn', approved: 'status-chip--good', rejected: 'status-chip--bad' }[status];
}

export function templateCategoryLabel(category: TemplateCategory): string {
    return category === 'marketing' ? __('Marketing') : __('Utility');
}

export function templateFromLabel(from: TemplateRow['from'], brand: string): string {
    return from === 'starter' ? __('Beely starter') : brand;
}

export function buttonKindLabel(kind: ButtonKind): string {
    return { voucher: __('Open voucher'), url: __('Open website'), call: __('Call'), optout: __('Stop promotions') }[kind];
}

export function buttonKindLine(kind: ButtonKind): string {
    return {
        voucher: __('Opens the member\'s voucher in the app. Linked automatically per campaign.'),
        url: __('Opens a web page'),
        call: __('Calls a phone number'),
        optout: __('Lets the member stop marketing messages. Recommended by Meta on marketing templates.'),
    }[kind];
}

/** The template's name as Meta keys it: lowercase, each run of other characters one `_`. */
export function metaName(name: string): string {
    return name
        .trim()
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '_')
        .replace(/^_+|_+$/g, '');
}

const BLANK = /\{\{\s*([a-z0-9_]+)\s*\}\}/gi;

/** The blanks in a text, in the order they first appear, each once, lowercased. */
export function blanksIn(text: string | null | undefined): string[] {
    const found: string[] = [];

    for (const match of (text ?? '').matchAll(BLANK)) {
        const key = match[1].toLowerCase();

        if (!found.includes(key)) {
            found.push(key);
        }
    }

    return found;
}

/** The blanks a template holds, the header's first: those Meta is shown an example for. */
export function templateBlanks(content: Pick<TemplateContent, 'header_type' | 'header_text' | 'body'>): string[] {
    return [...new Set([...blanksIn(content.header_type === 'text' ? content.header_text : null), ...blanksIn(content.body)])];
}

const PROMOTION = /(\d+%\s*off|free|deal|sale|offer|treat|voucher)/i;

/**
 * Meta's checks, as the server's `TemplateChecks::content` and its name checks but for the name already being taken,
 * which only a save can tell.
 */
export function templateProblems(name: string, content: TemplateContent, category: TemplateCategory, blanks: Blank[], limits: TemplateLimits, hasImage: boolean): Problem[] {
    const problems: Problem[] = [];
    const add = (field: string, message: string): void => {
        problems.push({ field, message });
    };
    const known = (key: string): boolean => blanks.some((blank) => blank.key === key);

    if (name.trim() === '') {
        add('name', __('Add a template name.'));
    } else if (name.trim().length > limits.name) {
        add('name', __('Keep the name to :max characters.', { max: limits.name }));
    } else if (metaName(name) === '') {
        add('name', __('Use letters or numbers in the name.'));
    }

    const body = content.body;
    const trimmed = body.trim();

    if (trimmed === '') {
        add('body', __('Add the message.'));
    } else {
        if (body.length > limits.body) {
            add('body', __('Keep the message to :max characters.', { max: formatNumber(limits.body) }));
        }

        for (const blank of blanksIn(body).filter((key) => !known(key))) {
            add('body', __('{{:blank}} is not a supported field. Use the field buttons above the message.', { blank }));
        }

        if (/^\{\{[^}]+\}\}/.test(trimmed)) {
            add('body', __('Meta rejects messages that start with a field. Add text before it.'));
        } else if (/\{\{[^}]+\}\}$/.test(trimmed)) {
            add('body', __('Meta rejects messages that end with a field. Add text or punctuation after it.'));
        }

        if (/\}\}\s*\{\{/.test(body)) {
            add('body', __('Add text between two fields.'));
        }
    }

    if (content.header_type === 'text') {
        const text = (content.header_text ?? '').trim();
        const inHeader = blanksIn(text);

        if (text === '') {
            add('header', __('Add the header text, or choose None.'));
        } else if (text.length > limits.header) {
            add('header', __('Keep the header to :max characters.', { max: limits.header }));
        } else if (inHeader.length > 1) {
            add('header', __('A header can hold one field at most.'));
        } else if (inHeader.length === 1 && !known(inHeader[0])) {
            add('header', __('{{:blank}} is not a supported field.', { blank: inHeader[0] }));
        }
    }

    if (content.header_type === 'image' && !hasImage) {
        add('header', __('Add the header image, or choose None.'));
    }

    const footer = (content.footer ?? '').trim();

    if (footer.length > limits.footer) {
        add('footer', __('Keep the footer to :max characters.', { max: limits.footer }));
    }

    if (blanksIn(footer).length > 0) {
        add('footer', __('A footer cannot contain personalisation fields.'));
    }

    content.buttons.forEach((button, i) => {
        const text = button.text.trim();

        if (text === '') {
            add(`buttons.${i}`, __('Add the button text.'));
        } else if (text.length > limits.buttonText) {
            add(`buttons.${i}`, __('Keep button text to :max characters.', { max: limits.buttonText }));
        }

        if (button.kind === 'url' && !/^https:\/\/\S+\.\S+/.test((button.url ?? '').trim())) {
            add(`buttons.${i}`, __('Add a web address starting with https://'));
        }

        if (button.kind === 'call' && (button.phone ?? '').replace(/\D/g, '').length < 9) {
            add(`buttons.${i}`, __('Add a phone number, e.g. +60 3 2345 6789.'));
        }
    });

    if (category === 'utility' && PROMOTION.test(`${body} ${content.header_type === 'text' ? (content.header_text ?? '') : ''}`)) {
        add('category', __('This reads as a promotion. Meta rejects promotions filed as Utility; choose Marketing.'));
    }

    return problems;
}

type Style = { bold?: boolean; italic?: boolean; strike?: boolean };

/** A piece of text as WhatsApp draws it: runs of words and blanks, each with its styling, and line breaks. */
export type TextPart = ({ kind: 'text'; text: string } & Style) | ({ kind: 'blank'; key: string; value: string | null } & Style) | { kind: 'break' };

const MARKED = /\u0001([a-z0-9_]+)\u0002/g;
const STYLE = /\*([^*\n]+)\*|(^|\s)_([^_\n]+)_|~([^~\n]+)~/g;

/**
 * The text in parts (the prototype's `fillText` then `rich`): each blank as its value (`fill`), or as itself when it
 * has none, and WhatsApp's *bold*, _italic_ and ~strike~ over the words and blanks they wrap. Without `rich` (SMS and
 * push) the marks are dropped, as those channels show none.
 */
export function textParts(text: string, fill: (key: string) => string | null, rich = true): TextPart[] {
    const parts: TextPart[] = [];
    const marked = text.replace(BLANK, (_all, key: string) => `\u0001${key.toLowerCase()}\u0002`);

    const run = (words: string, style: Style): void => {
        let at = 0;

        for (const match of words.matchAll(MARKED)) {
            const start = match.index ?? 0;

            if (start > at) {
                parts.push({ kind: 'text', text: words.slice(at, start), ...style });
            }

            const value = fill(match[1]);
            parts.push({ kind: 'blank', key: match[1], value: value === null || value === '' ? null : value, ...style });
            at = start + match[0].length;
        }

        if (at < words.length) {
            parts.push({ kind: 'text', text: words.slice(at), ...style });
        }
    };

    marked.split('\n').forEach((line, i) => {
        if (i > 0) {
            parts.push({ kind: 'break' });
        }

        let from = 0;

        for (const match of line.matchAll(STYLE)) {
            // _italic_ takes the space before it, which stays plain.
            const start = (match.index ?? 0) + (match[2] ?? '').length;

            run(line.slice(from, start), {});

            if (match[1] !== undefined) {
                run(match[1], rich ? { bold: true } : {});
            } else if (match[3] !== undefined) {
                run(match[3], rich ? { italic: true } : {});
            } else {
                run(match[4], rich ? { strike: true } : {});
            }

            from = (match.index ?? 0) + match[0].length;
        }

        run(line.slice(from), {});
    });

    return parts;
}

/** The text on one line, its styling marks dropped and each blank as itself: the list's preview of the message. */
export function plainText(text: string): string {
    return text
        .replace(/\*([^*\n]+)\*/g, '$1')
        .replace(/(^|\s)_([^_\n]+)_/g, '$1$2')
        .replace(/~([^~\n]+)~/g, '$1')
        .replace(/\s+/g, ' ')
        .trim();
}

/** The example Meta is shown for a blank: staff's, or the standard one. */
export function exampleFor(key: string, examples: Record<string, string>, blanks: Blank[]): string | null {
    const own = (examples[key] ?? '').trim();

    return own !== '' ? own : (blanks.find((blank) => blank.key === key)?.example ?? null);
}
