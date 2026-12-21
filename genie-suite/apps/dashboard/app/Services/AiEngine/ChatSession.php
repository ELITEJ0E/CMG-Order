<?php

namespace App\Services\AiEngine;

use App\Data\Ask\AskAnswerData;
use App\Exceptions\AiEngineException;
use App\Jobs\SendChatMessage;
use App\Models\ChatbotApiCall;
use App\Models\ChatbotChat;
use App\Models\ChatbotMessage;
use App\Services\AiData\AiDataGrants;
use App\Services\Dashboard\DashboardFilters;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class ChatSession
{
    public function __construct(
        private readonly AiEngineClient $agentClient,
        private readonly ChatbotRecorder $recorder,
        private readonly AskEvidenceLinks $evidenceLinks,
        private readonly StarterQuestions $starters,
        private readonly AiDataGrants $grants,
    ) {}

    /**
     * The person's active chat, started if there is none. A chat is bound to its person, not to a
     * Tenant: History lists their own past chats, never a colleague's. Its tenant_id is the Tenant
     * its latest question read (queuePrompt), which is the asker's.
     */
    public function resolveOrCreateActive(DashboardFilters $filters, int $userId, string $browserSessionId): ChatbotChat
    {
        $chat = $this->ownedBy($userId)
            ->where('status', ChatbotChat::STATUS_ACTIVE)
            ->latest('id')
            ->first();

        if ($chat instanceof ChatbotChat) {
            return $chat;
        }

        return ChatbotChat::query()->create([
            'tenant_id' => $filters->tenantId(),
            'user_id' => $userId,
            'browser_session_id' => $browserSessionId,
            'status' => ChatbotChat::STATUS_ACTIVE,
            'filters' => $filters->toArray(),
        ]);
    }

    /**
     * Lookup-only counterpart of resolveOrCreateActive() — used by the SSE stream endpoint, which
     * must never create a chat with default filters just because it was asked to watch one.
     */
    public function findActive(int $userId): ?ChatbotChat
    {
        return $this->ownedBy($userId)
            ->where('status', ChatbotChat::STATUS_ACTIVE)
            ->latest('id')
            ->first();
    }

    /**
     * Persists the user's message, with the brief it was asked about if any, and a pending
     * assistant reply, then dispatches the job that actually talks to the AI Engine. Returns
     * immediately — no HTTP call happens here, so this is safe to call from inside a web request
     * regardless of how long the agent takes to reply.
     *
     * @param  list<string>  $entitlements  the asker's plan, which the reply's data grant copies (ADR-042)
     *
     * @throws AiEngineException
     */
    public function queuePrompt(
        DashboardFilters $filters,
        int $userId,
        string $browserSessionId,
        string $message,
        array $entitlements,
        ?BriefAttachment $attachment = null,
    ): ChatbotChat {
        $this->agentClient->assertConfigured($filters);

        $chat = $this->resolveOrCreateActive($filters, $userId, $browserSessionId);

        if ($chat->messages()->where('status', ChatbotMessage::STATUS_PENDING)->exists()) {
            return $chat->fresh(['messages']);
        }

        // fulfil() runs later, on the queue worker, with no access to this request — it can only
        // rehydrate filters from what's stored on the chat. Refresh them here so a filter change
        // on this turn (e.g. a different date range) is what the agent actually sees, not
        // whatever was active when the chat was first created. The Tenant is the asker's now, so a
        // chat carried on from another Tenant never reads the one they left.
        $chat->update(['filters' => $filters->toArray(), 'tenant_id' => $filters->tenantId()]);

        $pendingMessage = DB::transaction(function () use ($chat, $message, $attachment): ChatbotMessage {
            $chat->messages()->create([
                'role' => ChatbotMessage::ROLE_USER,
                'content' => $message,
                'attachment' => $attachment?->toStored(),
                'status' => ChatbotMessage::STATUS_COMPLETE,
            ]);

            return $chat->messages()->create([
                'role' => ChatbotMessage::ROLE_ASSISTANT,
                'content' => '',
                'status' => ChatbotMessage::STATUS_PENDING,
            ]);
        });

        $call = $this->recorder->start($chat, $filters);

        SendChatMessage::dispatch($pendingMessage->id, $call->id, $entitlements);

        return $chat->fresh(['messages']);
    }

    /**
     * Re-queues the most recent failed assistant reply. Called by the queue worker's next run —
     * no HTTP call happens here either.
     *
     * @param  list<string>  $entitlements  the asker's plan, read now, as queuePrompt() takes it
     */
    public function retryLastFailed(DashboardFilters $filters, int $userId, string $browserSessionId, array $entitlements): ChatbotChat
    {
        $this->agentClient->assertConfigured($filters);

        $chat = $this->resolveOrCreateActive($filters, $userId, $browserSessionId);

        if ($chat->messages()->where('status', ChatbotMessage::STATUS_PENDING)->exists()) {
            return $chat->fresh(['messages']);
        }

        $failedMessage = $chat->messages()
            ->where('role', ChatbotMessage::ROLE_ASSISTANT)
            ->where('status', ChatbotMessage::STATUS_FAILED)
            ->latest('id')
            ->first();

        if ($failedMessage === null) {
            return $chat->fresh(['messages']);
        }

        $failedMessage->update([
            'status' => ChatbotMessage::STATUS_PENDING,
            'error_message' => null,
        ]);
        // Asked again, it reads the asker's Tenant now, as queuePrompt does.
        $chat->update(['tenant_id' => $filters->tenantId()]);

        $call = $this->recorder->start($chat, $filters);

        SendChatMessage::dispatch($failedMessage->id, $call->id, $entitlements);

        return $chat->fresh(['messages']);
    }

    /**
     * Runs the actual AI Engine HTTP call for a pending assistant message. Called by
     * SendChatMessage on the queue worker — deliberately outside any DB transaction, since
     * the agent call alone can take up to ai_engine.chat.timeout (120s by default). The call
     * carries a data grant for the chat's Tenant while it runs (AiDataGrants::during).
     *
     * @param  list<string>  $entitlements  the asker's plan, read when they asked
     */
    public function fulfil(ChatbotMessage $pendingMessage, ChatbotApiCall $call, array $entitlements): void
    {
        $chat = $pendingMessage->chat()->firstOrFail();
        $filters = DashboardFilters::fromArray(is_array($chat->filters) ? $chat->filters : [], $chat->tenant_id);
        $startedAt = now();

        $userMessage = $chat->messages()
            ->where('role', ChatbotMessage::ROLE_USER)
            ->where('id', '<', $pendingMessage->id)
            ->latest('id')
            ->first();

        if ($userMessage === null) {
            $this->finishFailed($pendingMessage, $call, 'No user message found for this reply.');

            return;
        }

        $history = $this->historyForAgent($chat, beforeMessageId: $userMessage->id);

        $throttleMs = (int) config('ai_engine.chat.stream_content_throttle_ms', 200);
        $lastWriteAt = 0.0;
        $lastWrittenContent = '';

        // Saves streamed text as it arrives, at most every throttle_ms unless 50 characters have come.
        $saveContent = function (string $content) use ($pendingMessage, $throttleMs, &$lastWriteAt, &$lastWrittenContent): void {
            if ($content === $lastWrittenContent) {
                return;
            }

            $now = microtime(true);

            if (
                $lastWrittenContent !== ''
                && ($now - $lastWriteAt) < ($throttleMs / 1000)
                && (strlen($content) - strlen($lastWrittenContent)) < 50
            ) {
                return;
            }

            $updated = ChatbotMessage::query()
                ->whereKey($pendingMessage->id)
                ->where('status', ChatbotMessage::STATUS_PENDING)
                ->update(['content' => $content]);

            if ($updated > 0) {
                $lastWriteAt = $now;
                $lastWrittenContent = $content;
            }
        };

        try {
            $result = $this->grants->during(
                $call,
                (int) $chat->tenant_id,
                $chat->user_id !== null ? (int) $chat->user_id : null,
                $entitlements,
                (int) config('ai_engine.chat.timeout', 120),
                fn (?string $dataGrant) => $this->agentClient->streamChat(
                    $userMessage->content,
                    $history,
                    $filters,
                    $saveContent,
                    $chat->conversation_token,
                    $chat->user_id !== null ? (int) $chat->user_id : null,
                    $this->attachmentOf($userMessage),
                    $dataGrant,
                ),
            );
        } catch (AiEngineException $exception) {
            $this->finishFailed(
                $pendingMessage,
                $call,
                $exception->getMessage(),
                statusCode: $exception->statusCode,
                requestPayload: $exception->requestPayload,
                responseBody: $exception->responseBody,
                bearerToken: $exception->bearerToken,
            );

            return;
        }

        // The outlets and items a card names link to their slide-ins by the keys found now, so
        // the reply links the same way on every later load.
        $answer = $result->structured !== null ? $this->evidenceLinks->link($result->structured, $filters) : null;

        // Guard against a concurrent endActive()/clear(): if the message is no longer pending
        // (session was cleared while this job was in flight), drop the result on the floor.
        // A query update skips the model's casts, so the answer is encoded here.
        $updated = ChatbotMessage::query()
            ->whereKey($pendingMessage->id)
            ->where('status', ChatbotMessage::STATUS_PENDING)
            ->update([
                'content' => $result->answer,
                'answer' => $answer !== null ? json_encode($answer->toArray(), JSON_THROW_ON_ERROR) : null,
                'status' => ChatbotMessage::STATUS_COMPLETE,
            ]);

        if ($updated === 0) {
            $this->recorder->finish(
                $call,
                success: false,
                errorMessage: 'Reply arrived after the session was cleared.',
                requestPayload: $result->requestPayload,
                responseBody: $result->responseBody,
                bearerToken: $result->bearerToken,
            );

            return;
        }

        if ($result->conversationId !== null && $result->conversationId !== $chat->conversation_token) {
            $chat->update(['conversation_token' => $result->conversationId]);
        }

        $this->recorder->finish(
            $call,
            success: true,
            statusCode: 200,
            payload: $result->payload,
            requestPayload: $result->requestPayload,
            responseBody: $result->responseBody,
            bearerToken: $result->bearerToken,
        );

        $this->writeHandoff($filters, $userMessage->content, $chat->fresh(['messages']), $result->answer, $startedAt);
    }

    /**
     * New Chat: the person's active chat ends, to History, and a reply still on its way fails.
     */
    public function endActive(int $userId): void
    {
        $chatIds = $this->ownedBy($userId)
            ->where('status', ChatbotChat::STATUS_ACTIVE)
            ->pluck('id');

        ChatbotMessage::query()
            ->whereIn('chatbot_chat_id', $chatIds)
            ->where('status', ChatbotMessage::STATUS_PENDING)
            ->update([
                'status' => ChatbotMessage::STATUS_FAILED,
                'error_message' => 'Session was cleared before Beely replied.',
            ]);

        ChatbotChat::query()
            ->whereIn('id', $chatIds)
            ->update([
                'status' => ChatbotChat::STATUS_ENDED,
                'ended_at' => now(),
            ]);
    }

    /**
     * History (hi-fi v1.2): the person's chats with a question asked in the last
     * ai_engine.chat.history_days, the latest first, each by its first question (or the brief it
     * quoted) and when it was last asked or answered.
     *
     * @return list<array{id: int, label: string, lastAt: string, isCurrent: bool}>
     */
    public function history(int $userId): array
    {
        return $this->inHistory($userId)
            ->with('firstQuestion')
            ->withMax('messages as last_at', 'created_at')
            ->orderByDesc('last_at')
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->filter(fn (ChatbotChat $chat): bool => $chat->firstQuestion !== null)
            ->map(fn (ChatbotChat $chat): array => [
                'id' => $chat->id,
                'label' => $this->quoteOf($chat->firstQuestion)['text'] ?? $chat->firstQuestion->content,
                'lastAt' => Carbon::parse($chat->getAttribute('last_at'))->toIso8601String(),
                'isCurrent' => $chat->status === ChatbotChat::STATUS_ACTIVE,
            ])
            ->values()
            ->all();
    }

    /**
     * Reopens one of the person's chats from History, to carry on in: it becomes their active
     * chat and the one they were in goes to History. A reply still on its way to that one is
     * kept, and lands in its own chat.
     *
     * @throws ModelNotFoundException when the chat isn't one of theirs in History
     */
    public function reopen(int $userId, int $chatId): ChatbotChat
    {
        $chat = $this->inHistory($userId)->findOrFail($chatId);

        if ($chat->status === ChatbotChat::STATUS_ACTIVE) {
            return $chat;
        }

        DB::transaction(function () use ($userId, $chat): void {
            $this->ownedBy($userId)
                ->where('status', ChatbotChat::STATUS_ACTIVE)
                ->update(['status' => ChatbotChat::STATUS_ENDED, 'ended_at' => now()]);

            $chat->update(['status' => ChatbotChat::STATUS_ACTIVE, 'ended_at' => null]);
        });

        return $chat;
    }

    /**
     * The person's chats, whichever Tenant they asked in.
     *
     * @return Builder<ChatbotChat>
     */
    private function ownedBy(int $userId): Builder
    {
        return ChatbotChat::query()->where('user_id', $userId);
    }

    /**
     * The person's chats History lists: a question asked within its window.
     *
     * @return Builder<ChatbotChat>
     */
    private function inHistory(int $userId): Builder
    {
        $since = now()->subDays((int) config('ai_engine.chat.history_days', 30));

        return $this->ownedBy($userId)
            ->whereHas('messages', fn (Builder $query) => $query
                ->where('role', ChatbotMessage::ROLE_USER)
                ->where('created_at', '>=', $since));
    }

    /**
     * @return array<string, mixed>
     */
    public function clientState(ChatbotChat $chat): array
    {
        $this->resolveStalePending($chat);
        $chat->loadMissing('messages');

        $isAwaitingReply = $chat->messages
            ->contains(fn (ChatbotMessage $message) => $message->status === ChatbotMessage::STATUS_PENDING);

        return [
            'chat' => [
                'id' => $chat->id,
                'status' => $chat->status,
                'isAwaitingReply' => $isAwaitingReply,
                // When its first question was asked, over the thread (v1.2's "Today, 11:42am").
                'startedAt' => $chat->messages->sortBy('id')->first()?->created_at?->toIso8601String(),
            ],
            'messages' => $chat->messages
                ->sortBy('id')
                ->values()
                ->map(fn (ChatbotMessage $message) => [
                    'id' => (string) $message->id,
                    'role' => $message->role === ChatbotMessage::ROLE_ASSISTANT ? 'bot' : 'user',
                    'content' => $message->content,
                    'quote' => $this->quoteOf($message),
                    'answer' => is_array($message->answer) ? AskAnswerData::from($message->answer) : null,
                    'status' => $message->status,
                    'errorMessage' => $message->error_message,
                ])
                ->all(),
            'suggestions' => $this->starters->questions(),
            // Demo only (ai_engine.starters.demo): the phase the questions are written for.
            'startersDemo' => $this->starters->demo() ? ['phase' => $this->starters->phase()->value] : null,
        ];
    }

    private function attachmentOf(ChatbotMessage $message): ?BriefAttachment
    {
        return is_array($message->attachment) ? BriefAttachment::fromStored($message->attachment) : null;
    }

    /**
     * The brief or item a question was asked about, quoted above it: when the brief was
     * written and its line.
     *
     * @return array{writtenAt: string|null, text: string}|null
     */
    private function quoteOf(ChatbotMessage $message): ?array
    {
        $attachment = $this->attachmentOf($message);

        return $attachment === null ? null : [
            'writtenAt' => $attachment->writtenAt,
            'text' => $attachment->quoteText(),
        ];
    }

    /**
     * A pending reply older than ai_engine.chat.max_duration means the worker died or the
     * request never made it onto the queue — there is nobody left who will ever resolve it.
     * Fail it out here so the client doesn't poll forever, and so the next queuePrompt() isn't
     * blocked by a phantom "already has a pending reply" guard.
     */
    private function resolveStalePending(ChatbotChat $chat): void
    {
        $maxDuration = (int) config('ai_engine.chat.max_duration', 300);

        $staleCount = ChatbotMessage::query()
            ->where('chatbot_chat_id', $chat->id)
            ->where('status', ChatbotMessage::STATUS_PENDING)
            ->where('created_at', '<', now()->subSeconds($maxDuration))
            ->update([
                'status' => ChatbotMessage::STATUS_FAILED,
                'error_message' => 'Beely took too long to respond. Please try again.',
            ]);

        if ($staleCount > 0) {
            $chat->unsetRelation('messages');
        }
    }

    private function finishFailed(
        ChatbotMessage $pendingMessage,
        ChatbotApiCall $call,
        string $errorMessage,
        ?int $statusCode = null,
        ?array $requestPayload = null,
        ?string $responseBody = null,
        ?string $bearerToken = null,
    ): void {
        ChatbotMessage::query()
            ->whereKey($pendingMessage->id)
            ->where('status', ChatbotMessage::STATUS_PENDING)
            ->update([
                'status' => ChatbotMessage::STATUS_FAILED,
                'error_message' => $errorMessage,
            ]);

        $this->recorder->finish(
            $call,
            success: false,
            statusCode: $statusCode,
            errorMessage: $errorMessage,
            requestPayload: $requestPayload,
            responseBody: $responseBody,
            bearerToken: $bearerToken,
        );
    }

    /**
     * @return list<array{role: string, content: string}>
     */
    private function historyForAgent(ChatbotChat $chat, int $beforeMessageId): array
    {
        return $chat->messages()
            ->where('status', ChatbotMessage::STATUS_COMPLETE)
            ->where('id', '<', $beforeMessageId)
            ->orderBy('id')
            ->get()
            ->map(fn (ChatbotMessage $message) => [
                'role' => $message->role,
                'content' => $message->content,
            ])
            ->all();
    }

    private function writeHandoff(
        DashboardFilters $filters,
        string $message,
        ChatbotChat $chat,
        string $reply,
        CarbonInterface $startedAt,
    ): void {
        if (! config('ai_engine.handoff.enabled')) {
            return;
        }

        $path = config('ai_engine.handoff.path');

        if (! is_string($path) || $path === '') {
            return;
        }

        $existing = File::exists($path)
            ? json_decode(File::get($path), true)
            : null;

        $apiCalls = is_array($existing) && isset($existing['api_calls']) && is_array($existing['api_calls'])
            ? $existing['api_calls']
            : [];

        $apiCalls[] = [
            'trigger_type' => 'manual',
            'started_at' => $startedAt->toIso8601String(),
            'completed_at' => now()->toIso8601String(),
            'success' => true,
            'chat_id' => $chat->id,
        ];

        $payload = [
            'filter' => array_merge(
                $filters->toArray(),
                ['tenant_id' => $filters->tenantId()],
            ),
            'message' => $message,
            'messages' => $chat->messages
                ->sortBy('id')
                ->values()
                ->map(fn (ChatbotMessage $row) => [
                    'role' => $row->role,
                    'content' => $row->content,
                ])
                ->all(),
            'reply' => $reply,
            'api_calls' => $apiCalls,
        ];

        File::ensureDirectoryExists(dirname($path));
        File::put($path, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
    }
}
