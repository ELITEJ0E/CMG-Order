import { useMediaQuery, useStorage } from '@vueuse/core';
import { computed, ref } from 'vue';
import type { BriefAttachmentDraft } from '@/lib/brief-quote';

/** The tool panels; one is open at a time. */
export type ToolPanelId = 'ask' | 'notifications';

const TOOLS: readonly ToolPanelId[] = ['ask', 'notifications'];

/**
 * A question handed to Ask Beely by a card (Today's Brief's Ask Beely, or one
 * of its items), with the brief or item it is about: the panel puts both in
 * its compose box for the person to send, then clears it.
 */
export interface AskDraft {
    question: string;
    attachment: BriefAttachmentDraft | null;
}

const askDraft = ref<AskDraft | null>(null);

/**
 * Which tool panel is open. It is the person's workspace, not what the page
 * shows, so it lives in the browser rather than the URL, and stays open from
 * page to page and across a reload.
 */
export function useToolPanel() {
    const stored = useStorage<ToolPanelId | null>('genie_tool_panel', null);

    const active = computed<ToolPanelId | null>(() =>
        stored.value !== null && TOOLS.includes(stored.value)
            ? stored.value
            : null,
    );

    /** From 1128px a panel sits beside the page; below, it slides over it. */
    const beside = useMediaQuery('(min-width: 1128px)');
    /** Under 1304px an open panel folds the rail to icons. */
    const foldsRail = useMediaQuery('(max-width: 1303.98px)');

    function open(tool: ToolPanelId) {
        stored.value = tool;
    }

    function toggle(tool: ToolPanelId) {
        stored.value = active.value === tool ? null : tool;
    }

    function close() {
        stored.value = null;
    }

    /** Opens Ask Beely with a question ready to send, and what it is about. */
    function ask(
        question: string,
        attachment: BriefAttachmentDraft | null = null,
    ) {
        askDraft.value = { question, attachment };
        stored.value = 'ask';
    }

    return { active, beside, foldsRail, open, toggle, close, ask, askDraft };
}
