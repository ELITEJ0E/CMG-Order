import type { CheckboxCheckedState } from 'reka-ui';

export function hydrateDraftFromApplied(
    appliedIds: string[],
    allOptionIds: string[],
): string[] {
    if (appliedIds.length === 0) {
        return [...allOptionIds];
    }

    return [...appliedIds];
}

export function normalizeAppliedSelection(
    ids: string[],
    optionCount: number,
): string[] {
    if (ids.length === 0 || ids.length === optionCount) {
        return [];
    }

    return ids;
}

export function selectionsEqual(a: string[], b: string[]): boolean {
    if (a.length !== b.length) {
        return false;
    }

    const sortedA = [...a].sort();
    const sortedB = [...b].sort();

    return sortedA.every((id, index) => id === sortedB[index]);
}

export function isDraftOptionSelected(
    optionId: string,
    draftSelection: string[],
): boolean {
    return draftSelection.includes(optionId);
}

export function isAllDraftSelected(
    draftSelection: string[],
    allOptionIds: string[],
): boolean {
    return (
        allOptionIds.length > 0 &&
        draftSelection.length === allOptionIds.length &&
        allOptionIds.every((id) => draftSelection.includes(id))
    );
}

export function selectAllCheckboxState(
    draftSelection: string[],
    allOptionIds: string[],
): CheckboxCheckedState {
    if (isAllDraftSelected(draftSelection, allOptionIds)) {
        return true;
    }

    if (draftSelection.length === 0) {
        return false;
    }

    return 'indeterminate';
}

export function toggleSelectAllDraft(
    draftSelection: string[],
    allOptionIds: string[],
): string[] {
    if (isAllDraftSelected(draftSelection, allOptionIds)) {
        return [];
    }

    return [...allOptionIds];
}

export function parseDraftChange(value: unknown): string[] {
    if (!Array.isArray(value)) {
        return [];
    }

    return value.filter((id): id is string => typeof id === 'string');
}
