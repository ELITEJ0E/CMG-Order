import { useMediaQuery } from '@vueuse/core';
import { ref } from 'vue';

/**
 * The How to read panel (CDP hi-fi v1.0 `SHELL.howTo`): the guide open, by the key its page gave it, or null. One is
 * open at a time; a page's guides live in the page (`HowToRead`), so leaving the page closes its guide. The shell
 * reads it to make room for the panel (`CdpShell`).
 */
export const openGuide = ref<string | null>(null);

/**
 * From 1128px the panel sits beside the page's pane, which narrows for it, and the page stays usable; below, it slides
 * over a scrim. The design system's tool panel's widths (the Dashboard's `useToolPanel`).
 */
export function usePanelBeside() {
    return useMediaQuery('(min-width: 1128px)');
}
