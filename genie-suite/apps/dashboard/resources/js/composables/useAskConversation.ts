import { usePage } from '@inertiajs/vue3';
import { computed, shallowRef } from 'vue';
import type { AskChatState, AskMessage } from '@/types/dashboard';
import type { TradingPhase } from '@/types/generated/Ask';

/** Ask Beely's conversation, as `/ask/chat` and the other Ask routes return it. */
export interface AskConversation {
    chat: AskChatState | null;
    messages: AskMessage[];
    suggestions: string[];
    /** Demo only (ai_engine.starters.demo): the phase the starter questions are written for. */
    startersDemo: { phase: TradingPhase } | null;
}

/*
 * The conversation as last loaded, with whose it is. It outlives the panel,
 * which unmounts when closed, so reopening shows the chat at once while it
 * refreshes; a person signing in after another, without a reload, starts
 * from nothing rather than from the other person's chat.
 */
const kept = shallowRef<{
    owner: string;
    conversation: AskConversation;
} | null>(null);

/**
 * Ask Beely's conversation, kept between the panel's openings. Null until it
 * first loads for the person signed in: the panel shows neither its start
 * screen nor a thread until it knows which is right.
 */
export function useAskConversation() {
    const page = usePage();
    const owner = computed(() => page.props.auth.user?.email ?? '');

    const conversation = computed<AskConversation | null>({
        get: () =>
            kept.value !== null && kept.value.owner === owner.value
                ? kept.value.conversation
                : null,
        set: (value) => {
            kept.value =
                value === null
                    ? null
                    : { owner: owner.value, conversation: value };
        },
    });

    return { conversation };
}
