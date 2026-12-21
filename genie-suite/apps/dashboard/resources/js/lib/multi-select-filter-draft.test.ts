import { describe, expect, it } from 'vitest';
import {
    hydrateDraftFromApplied,
    isAllDraftSelected,
    isDraftOptionSelected,
    normalizeAppliedSelection,
    parseDraftChange,
    selectAllCheckboxState,
    selectionsEqual,
    toggleSelectAllDraft,
} from '@/lib/multi-select-filter-draft';

const ALL_IDS = ['pos', 'grab', 'mini'];

describe('multi-select-filter-draft', () => {
    describe('hydrateDraftFromApplied', () => {
        it('expands applied empty to all option ids for display', () => {
            expect(hydrateDraftFromApplied([], ALL_IDS)).toEqual(ALL_IDS);
        });

        it('keeps partial applied selection', () => {
            expect(hydrateDraftFromApplied(['grab'], ALL_IDS)).toEqual([
                'grab',
            ]);
        });
    });

    describe('normalizeAppliedSelection', () => {
        it('maps empty draft to applied empty (all)', () => {
            expect(normalizeAppliedSelection([], ALL_IDS.length)).toEqual([]);
        });

        it('maps full draft to applied empty (all)', () => {
            expect(normalizeAppliedSelection(ALL_IDS, ALL_IDS.length)).toEqual(
                [],
            );
        });

        it('keeps partial selection', () => {
            expect(normalizeAppliedSelection(['grab'], ALL_IDS.length)).toEqual(
                ['grab'],
            );
        });
    });

    describe('draft vs all', () => {
        it('treats empty draft as none selected, not all', () => {
            expect(isDraftOptionSelected('pos', [])).toBe(false);
            expect(isAllDraftSelected([], ALL_IDS)).toBe(false);
            expect(selectAllCheckboxState([], ALL_IDS)).toBe(false);
        });

        it('treats hydrated all draft as all selected', () => {
            expect(isAllDraftSelected(ALL_IDS, ALL_IDS)).toBe(true);
            expect(selectAllCheckboxState(ALL_IDS, ALL_IDS)).toBe(true);
        });
    });

    describe('toggleSelectAllDraft', () => {
        it('clears when all are selected', () => {
            expect(toggleSelectAllDraft(ALL_IDS, ALL_IDS)).toEqual([]);
        });

        it('selects all from empty draft', () => {
            expect(toggleSelectAllDraft([], ALL_IDS)).toEqual(ALL_IDS);
        });

        it('selects all from partial draft', () => {
            expect(toggleSelectAllDraft(['grab'], ALL_IDS)).toEqual(ALL_IDS);
        });
    });

    describe('reopen after empty apply', () => {
        it('hydrates applied all as all checked on next open', () => {
            const applied = normalizeAppliedSelection([], ALL_IDS.length);
            expect(hydrateDraftFromApplied(applied, ALL_IDS)).toEqual(ALL_IDS);
            expect(
                isAllDraftSelected(
                    hydrateDraftFromApplied(applied, ALL_IDS),
                    ALL_IDS,
                ),
            ).toBe(true);
        });
    });

    describe('selectionsEqual', () => {
        it('compares ignoring order', () => {
            expect(selectionsEqual(['a', 'b'], ['b', 'a'])).toBe(true);
            expect(selectionsEqual(['a'], ['a', 'b'])).toBe(false);
        });
    });

    describe('parseDraftChange', () => {
        it('filters non-strings', () => {
            expect(parseDraftChange(['pos', 1, null, 'grab'])).toEqual([
                'pos',
                'grab',
            ]);
        });

        it('returns empty for non-array', () => {
            expect(parseDraftChange(null)).toEqual([]);
        });
    });
});
