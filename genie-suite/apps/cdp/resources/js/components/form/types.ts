/** A choice in a form kit dropdown: its value, its words, and the heading it sits under, if the list is grouped. */
export type DropdownOption<T extends string | number> = {
    value: T;
    label: string;
    group?: string;
    /** A line under the label: what the choice is, or why it can't be chosen. */
    sub?: string;
    /** Listed, but not to be chosen. */
    disabled?: boolean;
};

/** A builder step's mark (StepBar): done (visited, nothing missing), missing (visited, something to fix), or neither yet. */
export type StepState = 'done' | 'miss' | '';
