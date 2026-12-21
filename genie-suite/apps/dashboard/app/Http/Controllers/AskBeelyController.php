<?php

namespace App\Http\Controllers;

use App\Data\Ask\TradingPhase;
use App\Exceptions\AiEngineException;
use App\Http\Requests\AskBeelyMessageRequest;
use App\Models\ChatbotChat;
use App\Models\ChatbotMessage;
use App\Services\AiEngine\ChatSession;
use App\Services\AiEngine\StarterQuestions;
use App\Services\Dashboard\DashboardFilters;
use App\Support\TenantPlan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\StreamedEvent;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AskBeelyController extends Controller
{
    /** Ask Beely is a side panel now; the old page's address opens the dashboard. */
    public function show(Request $request): RedirectResponse
    {
        return redirect()->to(DashboardFilters::fromRequest($request)->appendTo(route('home')));
    }

    /** The panel's conversation: the person's active chat, started if there is none. */
    public function chat(Request $request, ChatSession $chatSession): JsonResponse
    {
        $filters = DashboardFilters::fromRequest($request);

        return response()->json($chatSession->clientState(
            $chatSession->resolveOrCreateActive($filters, $request->user()->id, $request->session()->getId()),
        ));
    }

    /** History: the person's past chats, the latest first. */
    public function history(Request $request, ChatSession $chatSession): JsonResponse
    {
        return response()->json([
            'threads' => $chatSession->history($request->user()->id),
            'keptDays' => (int) config('ai_engine.chat.history_days', 30),
        ]);
    }

    /** A chat from History, reopened to carry on in. */
    public function reopen(Request $request, ChatSession $chatSession, int $chat): JsonResponse
    {
        return response()->json($chatSession->clientState(
            $chatSession->reopen($request->user()->id, $chat),
        ));
    }

    /** Demo only (ai_engine.starters.demo): writes the starter questions for the phase picked. */
    public function starters(Request $request, ChatSession $chatSession, StarterQuestions $starters): JsonResponse
    {
        abort_unless($starters->demo(), 404);

        $validated = $request->validate(['phase' => ['required', Rule::enum(TradingPhase::class)]]);
        $starters->pickDemoPhase(TradingPhase::from($validated['phase']));

        return $this->chat($request, $chatSession);
    }

    public function store(AskBeelyMessageRequest $request, ChatSession $chatSession): JsonResponse
    {
        $filters = DashboardFilters::fromRequest($request);

        try {
            $chat = $chatSession->queuePrompt(
                $filters,
                $request->user()->id,
                $request->session()->getId(),
                $request->validated('message'),
                TenantPlan::entitlements($request),
                $request->attachment($filters->tenantId()),
            );
        } catch (AiEngineException $exception) {
            return $this->agentError($exception);
        }

        return response()->json($chatSession->clientState($chat));
    }

    public function retry(Request $request, ChatSession $chatSession): JsonResponse
    {
        $filters = DashboardFilters::fromRequest($request);

        try {
            $chat = $chatSession->retryLastFailed(
                $filters,
                $request->user()->id,
                $request->session()->getId(),
                TenantPlan::entitlements($request),
            );
        } catch (AiEngineException $exception) {
            return $this->agentError($exception);
        }

        return response()->json($chatSession->clientState($chat));
    }

    public function clear(Request $request, ChatSession $chatSession): JsonResponse
    {
        $filters = DashboardFilters::fromRequest($request);
        $chatSession->endActive($request->user()->id);

        return response()->json($chatSession->clientState(
            $chatSession->resolveOrCreateActive($filters, $request->user()->id, $request->session()->getId()),
        ));
    }

    /**
     * Server-sent-events endpoint the frontend watches while a reply is pending, in place of
     * polling /ask on a timer. EventSource only issues plain GETs with no custom headers/body,
     * so this doesn't take DashboardFilters — a chat is its user's, and the chat to watch is
     * whatever /ask already resolved, never created here.
     *
     * Each connection is capped at a short window rather than held open for the full reply
     * duration: this app runs on Octane, where a request in a sleep loop pins a worker for as
     * long as it runs, and that worker pool serves every route, not just this one. The bound bugs
     * the browser's EventSource into reconnecting on its own, so it still reads as "live" to the
     * user while capping how long any single wait can hold a worker hostage.
     */
    public function stream(Request $request, ChatSession $chatSession): StreamedResponse
    {
        $chat = $chatSession->findActive($request->user()->id);

        $windowSeconds = (int) config('ai_engine.stream.window_seconds', 20);
        $pollIntervalMicroseconds = (int) config('ai_engine.stream.poll_interval_ms', 750) * 1000;

        return response()->eventStream(function () use ($chat, $windowSeconds, $pollIntervalMicroseconds) {
            if (! $chat instanceof ChatbotChat) {
                yield new StreamedEvent('resolved', '1');

                return;
            }

            $deadline = now()->addSeconds($windowSeconds);
            $lastEmittedContent = null;
            $lastEmittedMessageId = null;

            do {
                $pendingMessage = $chat->messages()
                    ->where('status', ChatbotMessage::STATUS_PENDING)
                    ->latest('id')
                    ->first();

                if (! $pendingMessage instanceof ChatbotMessage) {
                    yield new StreamedEvent('resolved', '1');

                    return;
                }

                $messageId = (string) $pendingMessage->id;
                $content = $pendingMessage->content;

                if ($messageId !== $lastEmittedMessageId || $content !== $lastEmittedContent) {
                    yield new StreamedEvent('delta', json_encode([
                        'id' => $messageId,
                        'content' => $content,
                    ], JSON_THROW_ON_ERROR));

                    $lastEmittedMessageId = $messageId;
                    $lastEmittedContent = $content;
                }

                if (now()->greaterThanOrEqualTo($deadline)) {
                    break;
                }

                usleep($pollIntervalMicroseconds);
            } while (true);

            yield new StreamedEvent('timeout', '1');
        }, endStreamWith: null);
    }

    /** In the shape of a validation error, so the panel shows it where it shows those. */
    private function agentError(AiEngineException $exception): JsonResponse
    {
        return response()->json([
            'message' => $exception->getMessage(),
            'errors' => ['message' => [$exception->getMessage()]],
        ], 422);
    }
}
