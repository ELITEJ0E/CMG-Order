import { describe, expect, it } from 'vitest';
import { historySections, threadWhenText } from '@/lib/ask-history';
import type { AskThread } from '@/lib/ask-history';

/* Wednesday 18 Nov 2026, 3pm: the week began on Monday 16 Nov. */
const now = new Date(2026, 10, 18, 15, 0);

function thread(id: number, at: Date): AskThread {
    return {
        id,
        label: `Question ${id}`,
        lastAt: at.toISOString(),
        isCurrent: false,
    };
}

describe('historySections', () => {
    it('groups Today, Yesterday, Earlier this week and Earlier, latest first', () => {
        const sections = historySections(
            [
                thread(1, new Date(2026, 10, 18, 9, 15)),
                thread(2, new Date(2026, 10, 18, 11, 42)),
                thread(3, new Date(2026, 10, 17, 16, 30)),
                thread(4, new Date(2026, 10, 16, 10, 0)),
                thread(5, new Date(2026, 10, 15, 20, 0)),
            ],
            now,
        );

        expect(
            sections.map((section) => ({
                group: section.group,
                rows: section.rows.map((row) => [row.thread.id, row.time]),
            })),
        ).toEqual([
            {
                group: 'today',
                rows: [
                    [2, '11:42am'],
                    [1, '9:15am'],
                ],
            },
            { group: 'yesterday', rows: [[3, '4:30pm']] },
            { group: 'thisWeek', rows: [[4, 'Mon']] },
            { group: 'earlier', rows: [[5, '15 Nov']] },
        ]);
    });

    it('has no Earlier this week on a Tuesday: Monday is yesterday', () => {
        const tuesday = new Date(2026, 10, 17, 9, 0);

        expect(
            historySections(
                [
                    thread(1, new Date(2026, 10, 16, 10, 0)),
                    thread(2, new Date(2026, 10, 15, 10, 0)),
                ],
                tuesday,
            ).map((section) => section.group),
        ).toEqual(['yesterday', 'earlier']);
    });

    it('leaves out empty sections', () => {
        expect(historySections([], now)).toEqual([]);
    });
});

describe('threadWhenText', () => {
    it('says today and yesterday by name, else the date', () => {
        expect(threadWhenText(new Date(2026, 10, 18, 11, 42), now)).toEqual({
            day: 'today',
            text: '11:42am',
        });
        expect(threadWhenText(new Date(2026, 10, 17, 16, 30), now)).toEqual({
            day: 'yesterday',
            text: '4:30pm',
        });
        expect(threadWhenText(new Date(2026, 10, 16, 9, 15), now)).toEqual({
            day: null,
            text: '16 Nov 2026, 9:15am',
        });
    });
});
