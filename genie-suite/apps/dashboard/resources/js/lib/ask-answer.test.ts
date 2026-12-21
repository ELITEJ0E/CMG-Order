import { describe, expect, it } from 'vitest';
import { answerTone, followUpState, mentionSegments } from '@/lib/ask-answer';
import type { AnswerEvidenceData } from '@/types/generated/Ask';

function outlet(name: string, key: string | null): AnswerEvidenceData {
    return { kind: 'outlet', name, value: null, key };
}

describe('mentionSegments', () => {
    it('links each name the answer gives a key, wherever the sentence mentions it', () => {
        expect(
            mentionSegments('Imago KK fell; imago kk is the lowest.', [
                outlet('Imago KK', '140101'),
            ]),
        ).toEqual([
            { text: 'Imago KK', target: { kind: 'outlet', key: '140101' } },
            { text: ' fell; ', target: null },
            { text: 'imago kk', target: { kind: 'outlet', key: '140101' } },
            { text: ' is the lowest.', target: null },
        ]);
    });

    it('takes the longest name first and only whole words', () => {
        expect(
            mentionSegments('Mid Valley Southkey beat Mid Valleys.', [
                outlet('Mid Valley', '140003'),
                outlet('Mid Valley Southkey', '140012'),
            ]),
        ).toEqual([
            {
                text: 'Mid Valley Southkey',
                target: { kind: 'outlet', key: '140012' },
            },
            { text: ' beat Mid Valleys.', target: null },
        ]);
    });

    it("leaves names without a key as text, and reads a name's brackets as text", () => {
        expect(
            mentionSegments('JB City Square (Old) beat Nilai.', [
                outlet('JB City Square (Old)', '140103'),
                outlet('Nilai', null),
            ]),
        ).toEqual([
            {
                text: 'JB City Square (Old)',
                target: { kind: 'outlet', key: '140103' },
            },
            { text: ' beat Nilai.', target: null },
        ]);
    });

    it('is the whole sentence when nothing links', () => {
        expect(mentionSegments('Sales fell.', [])).toEqual([
            { text: 'Sales fell.', target: null },
        ]);
    });
});

describe('answerTone', () => {
    it('colours each status as the guidelines tag it', () => {
        expect(
            (['Critical', 'Monitor', 'Normal', 'Favourable'] as const).map(
                answerTone,
            ),
        ).toEqual(['bad', 'watch', 'neutral', 'good']);
    });
});

describe('followUpState', () => {
    const options = ['Channel breakdown', 'Category breakdown'];

    it('is open while nothing follows', () => {
        expect(followUpState(options, [])).toEqual({
            open: true,
            chosen: null,
        });
    });

    it('marks the choice the reader took', () => {
        expect(
            followUpState(options, [
                { role: 'user', content: ' channel breakdown ' },
                { role: 'bot', content: 'By channel…' },
            ]),
        ).toEqual({ open: false, chosen: 'Channel breakdown' });
    });

    it('is passed over when the reader asks something else', () => {
        expect(
            followUpState(options, [{ role: 'user', content: 'And Nilai?' }]),
        ).toEqual({ open: false, chosen: null });
    });
});
