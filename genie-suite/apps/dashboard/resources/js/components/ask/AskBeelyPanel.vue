<script setup lang="ts">
import { Bubble, BubbleContent } from '@genie/ui/components/bubble';
import { Marker, MarkerContent } from '@genie/ui/components/marker';
import {
    Message,
    MessageContent,
    MessageFooter,
} from '@genie/ui/components/message';
import {
    MessageScroller,
    MessageScrollerButton,
    MessageScrollerContent,
    MessageScrollerItem,
    MessageScrollerProvider,
    MessageScrollerViewport,
} from '@genie/ui/components/message-scroller';
import { TopbarTip } from '@genie/ui/components/topbar';
import {
    IconArrowRight,
    IconChevronLeft,
    IconHistory,
    IconMessagePlus,
    IconX,
} from '@tabler/icons-vue';
import {
    computed,
    nextTick,
    onMounted,
    onUnmounted,
    ref,
    useTemplateRef,
    watch,
} from 'vue';
import { toast } from 'vue-sonner';
import AskAnswerCard from '@/components/ask/AskAnswerCard.vue';
import AskFollowUp from '@/components/ask/AskFollowUp.vue';
import AskStartersDemo from '@/components/ask/AskStartersDemo.vue';
import AskThinkingIndicator from '@/components/ask/AskThinkingIndicator.vue';
import BeelyMark from '@/components/ask/BeelyMark.vue';
import ToolPanelFrame from '@/components/layout/ToolPanelFrame.vue';
import { useAskConversation } from '@/composables/useAskConversation';
import type { AskConversation } from '@/composables/useAskConversation';
import { useDashboardFilters } from '@/composables/useDashboardFilters';
import { useToolPanel } from '@/composables/useToolPanel';
import { __ } from '@/i18n';
import { followUpState } from '@/lib/ask-answer';
import { historySections, threadWhenText } from '@/lib/ask-history';
import type { AskHistoryGroup, AskThread } from '@/lib/ask-history';
import { renderAskMarkdown } from '@/lib/ask-markdown';
import {
    TYPEWRITER_CHAR_MS,
    fastForwardTypewriter,
    nextTypewriterReveal,
} from '@/lib/ask-typewriter';
import { briefTimeText } from '@/lib/brief-quote';
import type { BriefAttachmentDraft, BriefQuote } from '@/lib/brief-quote';
import {
    requestJson,
    responseMessage,
    responseStatus,
} from '@/lib/request-json';
import type { AskMessage } from '@/types/dashboard';
import type { AskAnswerData, TradingPhase } from '@/types/generated/Ask';

/**
 * Ask Beely, as a tool panel: it stays open from page to page, so it reads and
 * writes its conversation as JSON (`/ask/chat`, `/ask`, `/ask/retry`,
 * `/ask/clear`) and never reloads the page under it. Questions carry the
 * page's filters, so Beely answers for what the page shows.
 *
 * History (hi-fi v1.2) lists the person's past chats in the panel, in place of
 * the chat: a row reopens its chat to carry on in, ‹ Back returns to the one
 * they were in. New Chat sends the chat to History and starts an empty one.
 *
 * Today's Brief hands it a question with the brief, or one item, attached
 * (Today's Brief + Ask Beely Guidelines v1.0, §2.3): the compose box quotes
 * it above the question, × removes it, and once sent the quote sits above the
 * person's message.
 */
defineEmits<{
    close: [];
}>();

const EMPTY: AskConversation = {
    chat: null,
    messages: [],
    suggestions: [],
    startersDemo: null,
};

/*
 * The conversation as last loaded, kept while the panel is closed. Until the
 * first load settles, the panel shows neither the start screen nor a thread,
 * so a chat with messages never flashes the empty start first.
 */
const { conversation: kept } = useAskConversation();
const conversation = computed(() => kept.value ?? EMPTY);
const settled = ref(kept.value !== null);
const suggestions = computed(() => conversation.value.suggestions);
const { href } = useDashboardFilters();

const draft = ref('');
/** The brief or item attached to the question in the compose box. */
const attached = ref<BriefAttachmentDraft | null>(null);
/** The question a card handed over with it, until the person edits it. */
let handedQuestion = '';
const composer = useTemplateRef<HTMLTextAreaElement>('composer');
const { askDraft } = useToolPanel();

// A question handed over by a card waits in the compose box for the person.
watch(
    askDraft,
    (handed) => {
        if (handed === null) {
            return;
        }

        draft.value = handed.question;
        attached.value = handed.attachment;
        handedQuestion = handed.question;
        askDraft.value = null;
        void nextTick(() => composer.value?.focus());
    },
    { immediate: true },
);

/*
 * × on the quote: the brief comes off, and the question handed over with it
 * too, as it asks about "this"; a question the person wrote stays.
 */
function removeAttachment() {
    if (draft.value.trim() === handedQuestion.trim()) {
        draft.value = '';
    }

    attached.value = null;
    composer.value?.focus();
}

/** "Today's Brief · 11:42am": the quote's head. */
function quoteHead(quote: BriefQuote): string {
    return quote.writtenAt === null
        ? __("Today's Brief")
        : `${__("Today's Brief")} · ${briefTimeText(new Date(quote.writtenAt))}`;
}

/** A question waiting its turn, with the brief it is to be sent with. */
interface QueuedQuestion extends AskMessage {
    attachment: BriefAttachmentDraft | null;
}
const isSending = ref(false);
const isRetrying = ref(false);
const isClearing = ref(false);
const QUEUE_LIMIT = 3;
const clientQueued = ref<QueuedQuestion[]>([]);
const deltaContentById = ref<Record<string, string>>({});
const revealedContentById = ref<Record<string, string>>({});

const error = ref<string | null>(null);

/**
 * Send one request and take the conversation it returns. A refusal (a 4xx,
 * such as the agent being unavailable) shows in the thread; anything else,
 * as a toast.
 */
async function exchange(
    method: 'get' | 'post',
    path: string,
    data?: Record<string, unknown>,
): Promise<boolean> {
    try {
        kept.value = await requestJson<AskConversation>(
            method,
            href(path),
            data,
        );
        error.value = null;

        return true;
    } catch (failure) {
        const status = responseStatus(failure);

        if (status !== null && status < 500) {
            error.value =
                responseMessage(failure) ?? __('Beely could not reply.');
        } else {
            toast.error(__('Ask Beely is unavailable'), {
                description: __('Try again in a moment.'),
            });
        }

        return false;
    }
}

function loadConversation(): Promise<boolean> {
    return exchange('get', '/ask/chat').finally(() => {
        settled.value = true;
    });
}

/* Demo: the starter questions for the time of day picked. */
const pickingPhase = ref(false);

function pickStartersPhase(phase: TradingPhase) {
    pickingPhase.value = true;
    void exchange('post', '/ask/starters', { phase }).finally(() => {
        pickingPhase.value = false;
    });
}

onMounted(() => void loadConversation());

const isAwaitingReply = computed(
    () => conversation.value.chat?.isAwaitingReply ?? false,
);
const isBusy = computed(
    () =>
        isAwaitingReply.value ||
        isClearing.value ||
        isSending.value ||
        isRetrying.value,
);
const composerLocked = computed(
    () => isClearing.value || isSending.value || isRetrying.value,
);
const queueFull = computed(() => clientQueued.value.length >= QUEUE_LIMIT);
const canSend = computed(() => !composerLocked.value && !queueFull.value);

const displayMessages = computed((): AskMessage[] => {
    return conversation.value.messages.map((message) => {
        if (message.status !== 'pending') {
            return message;
        }

        const revealed = revealedContentById.value[message.id];

        if (revealed !== undefined) {
            return {
                ...message,
                content: revealed,
            };
        }

        return {
            ...message,
            content: '',
        };
    });
});
const showThinkingIndicator = computed(() => {
    if (!isAwaitingReply.value) {
        return false;
    }

    const last = displayMessages.value[displayMessages.value.length - 1];

    if (last?.role === 'bot' && last.status === 'pending') {
        return last.content.trim() === '';
    }

    return true;
});
const activeMessages = computed(() =>
    displayMessages.value.filter(
        (message) =>
            !(
                message.role === 'bot' &&
                message.status === 'pending' &&
                message.content.trim() === ''
            ),
    ),
);
const queuedMessages = computed(() => clientQueued.value);
const hasMessages = computed(
    () => displayMessages.value.length > 0 || clientQueued.value.length > 0,
);
const lastMessage = computed(
    () => activeMessages.value[activeMessages.value.length - 1] ?? null,
);
/** A finished reply Beely answered as a card, drawn instead of its text. */
function cardOf(message: AskMessage): AskAnswerData | null {
    return message.role === 'bot' &&
        message.status === 'complete' &&
        message.answer?.kind === 'card'
        ? message.answer
        : null;
}

/** Follow-ups closed with ×: gone for as long as the panel keeps the chat. */
const dismissedFollowUps = ref(new Set<string>());

interface ShownFollowUp {
    open: boolean;
    chosen: string | null;
}

/**
 * Each card's follow-up, by its reply's id, unless closed: open until the
 * reader sends anything (queued questions count), then marked with the
 * choice they took.
 */
const followUps = computed((): Record<string, ShownFollowUp> => {
    const shown: Record<string, ShownFollowUp> = {};
    const thread = [...activeMessages.value, ...clientQueued.value];

    thread.forEach((message, index) => {
        const followUp = cardOf(message)?.followUp;

        if (followUp && !dismissedFollowUps.value.has(message.id)) {
            shown[message.id] = followUpState(
                followUp.options,
                thread.slice(index + 1),
            );
        }
    });

    return shown;
});

function dismissFollowUp(message: AskMessage) {
    dismissedFollowUps.value = new Set(dismissedFollowUps.value).add(
        message.id,
    );
}

const canRetry = computed(
    () =>
        lastMessage.value?.role === 'bot' &&
        lastMessage.value?.status === 'failed',
);

let eventSource: EventSource | null = null;
let typewriterTimer: ReturnType<typeof setInterval> | null = null;
let typewriterMessageId: string | null = null;
let typewriterTarget = '';

function stopTypewriter() {
    if (typewriterTimer !== null) {
        clearInterval(typewriterTimer);
        typewriterTimer = null;
    }
}

function tickTypewriter() {
    if (typewriterMessageId === null) {
        return;
    }

    const current = revealedContentById.value[typewriterMessageId] ?? '';
    const next = nextTypewriterReveal(current, typewriterTarget);

    if (next === current) {
        if (next === typewriterTarget) {
            stopTypewriter();
        }

        return;
    }

    revealedContentById.value = {
        ...revealedContentById.value,
        [typewriterMessageId]: next,
    };
}

function ensureTypewriter(messageId: string, target: string) {
    typewriterMessageId = messageId;
    typewriterTarget = target;

    if (typewriterTimer === null) {
        typewriterTimer = setInterval(tickTypewriter, TYPEWRITER_CHAR_MS);
        tickTypewriter();
    }
}

watch(
    () => {
        const pending = conversation.value.messages.find(
            (message) => message.role === 'bot' && message.status === 'pending',
        );

        if (!pending) {
            return { id: null as string | null, target: '' };
        }

        return {
            id: pending.id,
            target: deltaContentById.value[pending.id] ?? pending.content,
        };
    },
    ({ id, target }) => {
        if (id === null) {
            stopTypewriter();
            typewriterMessageId = null;
            typewriterTarget = '';

            return;
        }

        ensureTypewriter(id, target);
    },
    { immediate: true },
);

function stopStreaming() {
    eventSource?.close();
    eventSource = null;
}

function startStreaming() {
    if (eventSource !== null) {
        return;
    }

    eventSource = new EventSource('/ask/stream');

    eventSource.addEventListener('delta', (event) => {
        try {
            const payload = JSON.parse(event.data) as {
                id: string;
                content: string;
            };

            deltaContentById.value = {
                ...deltaContentById.value,
                [payload.id]: payload.content,
            };
        } catch {
            // Ignore malformed delta frames; the next poll or reload will reconcile.
        }
    });

    eventSource.addEventListener('resolved', () => {
        stopStreaming();

        const snapped: Record<string, string> = {
            ...revealedContentById.value,
        };

        for (const [id, target] of Object.entries(deltaContentById.value)) {
            snapped[id] = fastForwardTypewriter(target);
        }

        revealedContentById.value = snapped;
        stopTypewriter();
        deltaContentById.value = {};
        void loadConversation();
    });

    eventSource.addEventListener('timeout', () => {});
}

watch(
    isAwaitingReply,
    (awaiting) => (awaiting ? startStreaming() : stopStreaming()),
    {
        immediate: true,
    },
);

onUnmounted(() => {
    stopStreaming();
    stopTypewriter();
});

function dispatchMessage(
    message: string,
    attachment: BriefAttachmentDraft | null = null,
) {
    isSending.value = true;

    void exchange('post', '/ask', {
        message,
        attachment:
            attachment === null
                ? null
                : { brief_id: attachment.briefId, item_id: attachment.itemId },
    }).finally(() => {
        isSending.value = false;
    });
}

/**
 * Sends the compose box's question with its attachment, or a question picked
 * elsewhere (a starter, a follow-up's choice) on its own, leaving the compose
 * box as the person left it.
 */
function submitDraft(override?: string) {
    const fromComposer = override === undefined;
    const message = (override ?? draft.value).trim();

    if (!message || !canSend.value) {
        return;
    }

    const attachment = fromComposer ? attached.value : null;

    if (fromComposer) {
        draft.value = '';
        attached.value = null;
    }

    if (isAwaitingReply.value) {
        if (queueFull.value) {
            return;
        }

        clientQueued.value = [
            ...clientQueued.value,
            {
                id: `queued-${Date.now()}-${clientQueued.value.length}`,
                role: 'user',
                content: message,
                quote:
                    attachment === null
                        ? null
                        : {
                              writtenAt: attachment.writtenAt,
                              text: attachment.text,
                          },
                answer: null,
                status: 'queued',
                errorMessage: null,
                attachment,
            },
        ];

        return;
    }

    dispatchMessage(message, attachment);
}

watch(isAwaitingReply, (awaiting, wasAwaiting) => {
    if (!wasAwaiting || awaiting || clientQueued.value.length === 0) {
        return;
    }

    const [next, ...rest] = clientQueued.value;

    if (!next) {
        return;
    }

    clientQueued.value = rest;
    dispatchMessage(next.content, next.attachment);
});

function retryLastFailed() {
    if (!canRetry.value || isBusy.value) {
        return;
    }

    isRetrying.value = true;

    void exchange('post', '/ask/retry').finally(() => {
        isRetrying.value = false;
    });
}

function dropQueued(message: AskMessage) {
    if (message.status !== 'queued') {
        return;
    }

    clientQueued.value = clientQueued.value.filter(
        (queued) => queued.id !== message.id,
    );
}

function handleSuggestionClick(suggestion: string) {
    if (!canSend.value) {
        return;
    }

    submitDraft(suggestion);
}

/* New Chat: the chat goes to History, so nothing is lost and nothing is asked. */
function newChat() {
    if (isBusy.value) {
        return;
    }

    isClearing.value = true;
    view.value = 'chat';

    void exchange('post', '/ask/clear')
        .then((cleared) => {
            if (cleared) {
                draft.value = '';
                attached.value = null;
                clientQueued.value = [];
            }
        })
        .finally(() => {
            isClearing.value = false;
        });
}

/* History: the person's past chats, in the panel in place of the chat. */
const view = ref<'chat' | 'history'>('chat');
const threads = ref<AskThread[] | null>(null);
/** How many days History keeps (ai_engine.chat.history_days). */
const keptDays = ref(30);
const reopening = ref<number | null>(null);
const sections = computed(() => historySections(threads.value ?? []));
const historyList = useTemplateRef<HTMLElement>('historyList');
const backButton = useTemplateRef<HTMLButtonElement>('backButton');

const GROUP_TITLES: Record<AskHistoryGroup, () => string> = {
    today: () => __('Today'),
    yesterday: () => __('Yesterday'),
    thisWeek: () => __('Earlier this week'),
    earlier: () => __('Earlier'),
};

async function openHistory() {
    view.value = 'history';
    threads.value = null;

    try {
        const history = await requestJson<{
            threads: AskThread[];
            keptDays: number;
        }>('get', href('/ask/history'));

        threads.value = history.threads;
        keptDays.value = history.keptDays;
    } catch {
        threads.value = [];
        toast.error(__('History is unavailable'), {
            description: __('Try again in a moment.'),
        });
    }

    // The first row, or ‹ Back when there is none, as v1.2 moves focus.
    await nextTick();
    (
        historyList.value?.querySelector<HTMLElement>('.ask-history-row') ??
        backButton.value
    )?.focus({ preventScroll: true });
}

function closeHistory() {
    view.value = 'chat';
    void nextTick(() => composer.value?.focus());
}

/*
 * A row reopens its chat. Questions still queued for the chat being left
 * stay with it: they are dropped rather than sent into the reopened one.
 */
function reopenThread(thread: AskThread) {
    if (thread.isCurrent) {
        closeHistory();

        return;
    }

    reopening.value = thread.id;

    void exchange('post', `/ask/chats/${thread.id}/reopen`)
        .then((reopened) => {
            if (reopened) {
                clientQueued.value = [];
                closeHistory();
            }
        })
        .finally(() => {
            reopening.value = null;
        });
}

/** Over the thread, when its first question was asked: "Today, 11:42am". */
const threadWhen = computed(() => {
    const startedAt = conversation.value.chat?.startedAt;

    if (!startedAt) {
        return null;
    }

    const when = threadWhenText(new Date(startedAt));

    return when.day === 'today'
        ? __('Today, :time', { time: when.text })
        : when.day === 'yesterday'
          ? __('Yesterday, :time', { time: when.text })
          : when.text;
});

function handleKeydown(event: KeyboardEvent) {
    if (event.key !== 'Enter' || event.shiftKey || event.isComposing) {
        return;
    }

    event.preventDefault();
    submitDraft();
}

function botHtml(content: string): string {
    return renderAskMarkdown(content);
}
</script>

<template>
    <ToolPanelFrame
        :title="view === 'history' ? __('History') : __('Ask Beely')"
        @close="$emit('close')"
    >
        <template #icon>
            <button
                v-if="view === 'history'"
                ref="backButton"
                type="button"
                class="ask-back"
                @click="closeHistory"
            >
                <IconChevronLeft :size="14" :stroke-width="2.2" />
                {{ __('Back') }}
            </button>
            <BeelyMark v-else class="mr-1 shrink-0" :size="22" />
        </template>
        <template v-if="view === 'chat'" #actions>
            <TopbarTip :text="__('History')">
                <button
                    type="button"
                    class="tb-ibtn"
                    :aria-label="__('History')"
                    @click="openHistory"
                >
                    <IconHistory class="size-4" aria-hidden="true" />
                </button>
            </TopbarTip>
            <TopbarTip v-if="hasMessages" :text="__('New Chat')">
                <button
                    type="button"
                    class="tb-ibtn"
                    :aria-label="__('New Chat')"
                    :disabled="isBusy"
                    @click="newChat"
                >
                    <IconMessagePlus class="size-4" aria-hidden="true" />
                </button>
            </TopbarTip>
        </template>
        <div
            v-if="view === 'history'"
            ref="historyList"
            class="ask-history"
            :aria-busy="threads === null"
        >
            <template v-if="threads !== null">
                <section
                    v-for="section in sections"
                    :key="section.group"
                    class="ask-history-group"
                >
                    <h3>{{ GROUP_TITLES[section.group]() }}</h3>
                    <button
                        v-for="row in section.rows"
                        :key="row.thread.id"
                        type="button"
                        class="ask-history-row"
                        :class="{ 'is-current': row.thread.isCurrent }"
                        :title="row.thread.label"
                        :aria-current="row.thread.isCurrent || undefined"
                        :disabled="reopening !== null"
                        @click="reopenThread(row.thread)"
                    >
                        <span class="ask-history-q">{{
                            row.thread.label
                        }}</span>
                        <span class="ask-history-t">{{ row.time }}</span>
                    </button>
                </section>
                <p v-if="sections.length === 0" class="ask-history-none">
                    {{ __('No questions yet') }}
                </p>
                <p class="ask-history-note">
                    {{
                        __('History is kept for :days days only.', {
                            days: keptDays,
                        })
                    }}
                </p>
            </template>
        </div>
        <div v-else class="ask-panel flex min-h-0 w-full flex-1 flex-col">
            <!-- Demo: over the line under the head, out of the chat. -->
            <AskStartersDemo
                v-if="settled && conversation.startersDemo && !hasMessages"
                :phase="conversation.startersDemo.phase"
                :disabled="pickingPhase"
                @pick="pickStartersPhase"
            />
            <MessageScrollerProvider
                :auto-scroll="true"
                default-scroll-position="last-anchor"
            >
                <div
                    class="flex min-h-0 flex-1 flex-col px-5 pt-5 pb-4"
                    :class="{ 'ask-empty': settled && !hasMessages }"
                >
                    <div v-if="settled && !hasMessages" class="ask-start">
                        <div class="ask-hero">
                            <BeelyMark pose="attentive" :size="96" />
                            <h3>{{ __('What would you like to know?') }}</h3>
                        </div>

                        <div v-if="suggestions.length" class="ask-suggestions">
                            <p>{{ __('Questions to start with') }}</p>
                            <ul>
                                <li
                                    v-for="suggestion in suggestions"
                                    :key="suggestion"
                                >
                                    <button
                                        type="button"
                                        :disabled="!canSend"
                                        @click="
                                            handleSuggestionClick(suggestion)
                                        "
                                    >
                                        {{ suggestion }}
                                    </button>
                                </li>
                            </ul>
                        </div>
                    </div>

                    <MessageScroller
                        v-else-if="hasMessages"
                        class="min-h-0 flex-1"
                    >
                        <MessageScrollerViewport>
                            <MessageScrollerContent class="gap-4 py-1">
                                <MessageScrollerItem
                                    v-if="threadWhen"
                                    message-id="when"
                                >
                                    <p class="ask-when">{{ threadWhen }}</p>
                                </MessageScrollerItem>
                                <MessageScrollerItem
                                    v-for="(message, index) in activeMessages"
                                    :key="message.id"
                                    :message-id="message.id"
                                    :scroll-anchor="message.role === 'user'"
                                >
                                    <Message
                                        :align="
                                            message.role === 'user'
                                                ? 'end'
                                                : 'start'
                                        "
                                    >
                                        <MessageContent>
                                            <AskAnswerCard
                                                v-if="cardOf(message)"
                                                :answer="cardOf(message)!"
                                            />
                                            <Bubble
                                                v-else
                                                :align="
                                                    message.role === 'user'
                                                        ? 'end'
                                                        : 'start'
                                                "
                                                :variant="
                                                    message.status === 'failed'
                                                        ? 'destructive'
                                                        : message.role === 'bot'
                                                          ? 'ghost'
                                                          : 'default'
                                                "
                                                :class="{
                                                    'ask-question':
                                                        message.role ===
                                                            'user' &&
                                                        message.status !==
                                                            'failed',
                                                }"
                                            >
                                                <BubbleContent>
                                                    <div
                                                        v-if="
                                                            message.role ===
                                                                'bot' &&
                                                            message.status !==
                                                                'failed'
                                                        "
                                                        class="typeset typeset-chat"
                                                        v-html="
                                                            botHtml(
                                                                message.content,
                                                            )
                                                        "
                                                    />
                                                    <template v-else>
                                                        <span
                                                            v-if="message.quote"
                                                            class="ask-quoted"
                                                        >
                                                            <b>{{
                                                                quoteHead(
                                                                    message.quote,
                                                                )
                                                            }}</b>
                                                            {{
                                                                message.quote
                                                                    .text
                                                            }}
                                                        </span>
                                                        <span
                                                            class="whitespace-pre-wrap"
                                                        >
                                                            {{
                                                                message.status ===
                                                                'failed'
                                                                    ? (message.errorMessage ??
                                                                      'Beely could not reply.')
                                                                    : message.content
                                                            }}
                                                        </span>
                                                    </template>
                                                </BubbleContent>
                                            </Bubble>
                                            <AskFollowUp
                                                v-if="
                                                    cardOf(message)?.followUp &&
                                                    followUps[message.id]
                                                "
                                                :follow-up="
                                                    cardOf(message)!.followUp!
                                                "
                                                :open="
                                                    followUps[message.id].open
                                                "
                                                :chosen="
                                                    followUps[message.id].chosen
                                                "
                                                :disabled="!canSend"
                                                @choose="submitDraft"
                                                @dismiss="
                                                    dismissFollowUp(message)
                                                "
                                            />
                                            <MessageFooter
                                                v-if="
                                                    message.status ===
                                                        'failed' &&
                                                    index ===
                                                        activeMessages.length -
                                                            1
                                                "
                                            >
                                                <button
                                                    type="button"
                                                    class="rounded-md px-1 py-0.5 text-[13px] font-semibold text-destructive underline decoration-dotted underline-offset-2 disabled:pointer-events-none disabled:opacity-50"
                                                    :disabled="isBusy"
                                                    @click="retryLastFailed"
                                                >
                                                    Retry
                                                </button>
                                            </MessageFooter>
                                        </MessageContent>
                                    </Message>
                                </MessageScrollerItem>

                                <MessageScrollerItem
                                    v-if="showThinkingIndicator"
                                    message-id="thinking"
                                    class="[content-visibility:visible]"
                                >
                                    <AskThinkingIndicator />
                                </MessageScrollerItem>

                                <MessageScrollerItem
                                    v-for="message in queuedMessages"
                                    :key="message.id"
                                    :message-id="message.id"
                                    scroll-anchor
                                >
                                    <Message align="end">
                                        <MessageContent>
                                            <Bubble
                                                align="end"
                                                class="ask-question opacity-70"
                                            >
                                                <BubbleContent>
                                                    <span
                                                        v-if="message.quote"
                                                        class="ask-quoted"
                                                    >
                                                        <b>{{
                                                            quoteHead(
                                                                message.quote,
                                                            )
                                                        }}</b>
                                                        {{ message.quote.text }}
                                                    </span>
                                                    {{ message.content }}
                                                </BubbleContent>
                                            </Bubble>
                                            <MessageFooter>
                                                <button
                                                    type="button"
                                                    class="rounded-md p-0.5 text-muted-foreground transition-colors hover:text-destructive"
                                                    aria-label="Remove queued message"
                                                    @click="dropQueued(message)"
                                                >
                                                    Remove
                                                </button>
                                            </MessageFooter>
                                        </MessageContent>
                                    </Message>
                                </MessageScrollerItem>

                                <MessageScrollerItem
                                    v-if="error"
                                    message-id="error"
                                >
                                    <Marker variant="border">
                                        <MarkerContent class="text-destructive">
                                            {{ error }}
                                        </MarkerContent>
                                    </Marker>
                                </MessageScrollerItem>
                            </MessageScrollerContent>
                        </MessageScrollerViewport>
                        <MessageScrollerButton direction="end" />
                    </MessageScroller>
                </div>
            </MessageScrollerProvider>

            <div class="ask-composer shrink-0">
                <div
                    class="ask-compose"
                    :class="{ 'ask-compose--quoted': attached }"
                >
                    <div v-if="attached" class="ask-quote">
                        <span class="ask-quote-head">{{
                            quoteHead(attached)
                        }}</span>
                        <span class="ask-quote-text">{{ attached.text }}</span>
                        <button
                            type="button"
                            class="ask-quote-remove"
                            :aria-label="__('Remove the brief')"
                            @click="removeAttachment"
                        >
                            <IconX :size="14" :stroke-width="2.5" />
                        </button>
                    </div>
                    <div class="ask-compose-row">
                        <textarea
                            ref="composer"
                            v-model="draft"
                            rows="1"
                            :aria-label="__('Ask a question')"
                            class="field-sizing-content max-h-40 min-h-11 flex-1 resize-none overflow-y-auto bg-transparent py-[10px] pl-3 text-[15px] outline-none placeholder:text-(--ink4) disabled:pointer-events-none disabled:cursor-not-allowed disabled:opacity-50"
                            :placeholder="
                                isAwaitingReply
                                    ? 'Ask a follow-up — it will wait in queue…'
                                    : 'Ask a question…'
                            "
                            :disabled="composerLocked"
                            @keydown="handleKeydown"
                        />
                        <button
                            type="button"
                            class="ask-send"
                            :aria-label="__('Send')"
                            :disabled="!canSend || draft.trim() === ''"
                            @click="submitDraft()"
                        >
                            <IconArrowRight
                                class="size-4"
                                :stroke-width="2.2"
                                aria-hidden="true"
                            />
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </ToolPanelFrame>
</template>
