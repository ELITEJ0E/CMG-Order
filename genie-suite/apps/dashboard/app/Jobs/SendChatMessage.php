<?php

namespace App\Jobs;

use App\Models\ChatbotApiCall;
use App\Models\ChatbotMessage;
use App\Services\AiEngine\ChatSession;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class SendChatMessage implements ShouldQueue
{
    use Queueable;

    public int $timeout = 150;

    public int $tries = 1;

    /**
     * @param  list<string>  $entitlements  the asker's plan, for the reply's data grant (ADR-042)
     */
    public function __construct(
        public int $messageId,
        public int $callId,
        public array $entitlements = [],
    ) {}

    public function handle(ChatSession $session): void
    {
        $message = ChatbotMessage::query()->find($this->messageId);

        if ($message === null || $message->status !== ChatbotMessage::STATUS_PENDING) {
            return;
        }

        $call = ChatbotApiCall::query()->find($this->callId);

        if ($call === null) {
            return;
        }

        try {
            $session->fulfil($message, $call, $this->entitlements);
        } catch (Throwable $exception) {
            Log::error('AI Engine chat reply failed', [
                'message_id' => $this->messageId,
                'call_id' => $this->callId,
                'message' => $exception->getMessage(),
            ]);

            $this->markFailed('Beely ran into an unexpected error. Please try again.');
        }
    }

    public function failed(?Throwable $exception): void
    {
        $this->markFailed($exception?->getMessage() ?? 'AI Engine chat reply job failed.');
    }

    private function markFailed(string $errorMessage): void
    {
        ChatbotMessage::query()
            ->whereKey($this->messageId)
            ->where('status', ChatbotMessage::STATUS_PENDING)
            ->update([
                'status' => ChatbotMessage::STATUS_FAILED,
                'error_message' => $errorMessage,
            ]);
    }
}
