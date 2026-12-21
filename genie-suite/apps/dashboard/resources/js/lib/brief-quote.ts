import { dateText, timeText } from '@/lib/date-text';

/**
 * Today's Brief, or one of its items, quoted above an Ask Beely question
 * (Today's Brief + Ask Beely Guidelines v1.0, §2.3): when the brief was
 * written, and its headline or the item's line.
 */
export interface BriefQuote {
    /** ISO 8601; null for a quote kept without its time. */
    writtenAt: string | null;
    text: string;
}

/** What a card hands Ask Beely: the quote, and the brief or item to attach. */
export interface BriefAttachmentDraft extends BriefQuote {
    briefId: number;
    /** Null for the whole brief. */
    itemId: number | null;
}

/**
 * When a brief was written, as the card and a quote show it: the time alone
 * for one written today ("11:42am"), else the day too ("17 Nov 2026, 7:30am").
 */
export function briefTimeText(writtenAt: Date, now: Date = new Date()): string {
    const time = timeText(writtenAt.getHours(), writtenAt.getMinutes());

    return now.toDateString() === writtenAt.toDateString()
        ? time
        : `${dateText(writtenAt)}, ${time}`;
}
