<?php

namespace App\Services\AiEngine;

use App\Models\ChatbotApiCall;
use App\Models\ChatbotChat;
use App\Services\Dashboard\DashboardFilters;

class ChatbotRecorder
{
    public function start(ChatbotChat $chat, DashboardFilters $filters, string $triggerType = 'manual'): ChatbotApiCall
    {
        return ChatbotApiCall::query()->create([
            'chatbot_chat_id' => $chat->id,
            'trigger_type' => $triggerType,
            'filters' => $filters->toArray(),
            'started_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $payload
     * @param  array<string, mixed>|null  $requestPayload
     */
    public function finish(
        ChatbotApiCall $call,
        bool $success,
        ?int $statusCode = null,
        ?string $errorMessage = null,
        ?array $payload = null,
        ?array $requestPayload = null,
        ?string $responseBody = null,
        ?string $bearerToken = null,
    ): void {
        $call->update([
            'success' => $success,
            'status_code' => $statusCode,
            'error_message' => $errorMessage,
            'response_payload' => $payload,
            'request_payload' => $requestPayload,
            'bearer_token' => $bearerToken,
            'response_body' => $responseBody,
            'completed_at' => now(),
        ]);
    }
}
