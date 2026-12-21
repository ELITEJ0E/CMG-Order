import type { DetailTarget } from '@/lib/detail-preview';
import type { AskMessage } from '@/types/dashboard';
import type { StatusPillTone } from '@/types/dashboard-viz';
import type { AnswerEvidenceData, AnswerStatus } from '@/types/generated/Ask';

/** A run of an answer's sentence: plain text, or a name that opens its slide-in. */
export interface MentionSegment {
    text: string;
    target: DetailTarget | null;
}

/** An evidence row's slide-in, or null when its name matched no one outlet or item. */
export function evidenceTarget(
    evidence: AnswerEvidenceData,
): DetailTarget | null {
    return evidence.key === null
        ? null
        : { kind: evidence.kind, key: evidence.key };
}

function escapeRegExp(text: string): string {
    return text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

/**
 * `text` split around the outlets and items the answer names, so each can
 * link to its slide-in wherever the sentence mentions it. A name matches as
 * a whole word, ignoring case, and the longest first, so "Mid Valley
 * Southkey" is never read as "Mid Valley". Names without a key stay text.
 */
export function mentionSegments(
    text: string,
    evidence: readonly AnswerEvidenceData[],
): MentionSegment[] {
    const targets = new Map<string, DetailTarget>();

    for (const item of evidence) {
        const target = evidenceTarget(item);
        const name = item.name.trim().toLowerCase();

        if (target !== null && name !== '' && !targets.has(name)) {
            targets.set(name, target);
        }
    }

    if (targets.size === 0) {
        return [{ text, target: null }];
    }

    const names = [...targets.keys()].sort((a, b) => b.length - a.length);
    const pattern = new RegExp(
        `(?<![\\p{L}\\p{N}])(?:${names.map(escapeRegExp).join('|')})(?![\\p{L}\\p{N}])`,
        'giu',
    );

    const segments: MentionSegment[] = [];
    let from = 0;

    for (const match of text.matchAll(pattern)) {
        const at = match.index;

        if (at > from) {
            segments.push({ text: text.slice(from, at), target: null });
        }

        segments.push({
            text: match[0],
            target: targets.get(match[0].toLowerCase()) ?? null,
        });
        from = at + match[0].length;
    }

    if (from < text.length) {
        segments.push({ text: text.slice(from), target: null });
    }

    return segments;
}

/** The status colour an answer's status takes (the guidelines' tags). */
export function answerTone(status: AnswerStatus): StatusPillTone {
    switch (status) {
        case 'Critical':
            return 'bad';
        case 'Monitor':
            return 'watch';
        case 'Favourable':
            return 'good';
        case 'Normal':
            return 'neutral';
    }
}

/**
 * Where a card's follow-up stands, from the messages after it: open while
 * nothing follows; answered once anything does, with the choice the reader
 * took (their next question, if it is one of the two) or none when they
 * asked something else instead.
 */
export function followUpState(
    options: readonly string[],
    later: readonly Pick<AskMessage, 'role' | 'content'>[],
): { open: boolean; chosen: string | null } {
    if (later.length === 0) {
        return { open: true, chosen: null };
    }

    const asked = later
        .find((message) => message.role === 'user')
        ?.content.trim()
        .toLowerCase();

    return {
        open: false,
        chosen:
            options.find((option) => option.trim().toLowerCase() === asked) ??
            null,
    };
}
