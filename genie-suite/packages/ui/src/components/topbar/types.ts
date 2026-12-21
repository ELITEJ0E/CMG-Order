/** The data status pill's words, each already translated by the app. */
export interface DataStatusText {
    /** The pill's words: "Updated 2 minutes ago". */
    words: string;
    /** The words' button, for a screen reader: "Data Status, updated 2 minutes ago". */
    label: string;
    /** The words' tooltip. */
    hint: string;
    /** The popover's name: "Data Status". */
    title: string;
    /** "Last synced". */
    lastSynced: string;
    /** The last sync's moment, or what stands for it before the first. */
    synced: string;
    /** "Sync Now" and "Syncing…", the popover's button. */
    syncNow: string;
    syncing: string;
    /** The joined Sync button's tooltip ("Sync now") and its name for a screen reader. */
    syncHint: string;
    syncLabel: string;
}

/** A line of a data status section, and a grey note under it. */
export const DataStatusLine = 'mb-(--sp-3) text-(length:--t-cap) text-(--ink2) last:mb-0';
export const DataStatusNote = 'm-0 text-(length:--t-cap) text-(--ink3)';

/** Export's words, each already translated by the app. */
export interface ExportText {
    /** The button's name and tooltip, the popover's title and its button: "Export". */
    export: string;
    /** "This page only". */
    thisPageOnly: string;
    /** "View", "Current View", "Default View" and what the Default View is: "Last 28 days, no filters" in the prototype; each app says its own default. */
    view: string;
    currentView: string;
    defaultView: string;
    defaultViewNote: string;
    /** "Format" and "Excel (.xlsx)". */
    format: string;
    excel: string;
}
