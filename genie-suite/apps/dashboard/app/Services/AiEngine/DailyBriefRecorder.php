<?php

namespace App\Services\AiEngine;

use App\Data\Brief\BriefItemStatus;
use App\Models\DailyBrief;
use App\Models\DailyBriefApiCall;
use Illuminate\Support\Facades\DB;

/**
 * Records a call to the AI Engine's /business-brief/generate and, when it
 * returns a brief, saves the brief and its items. A reply that is not a brief
 * fails the call, so it never becomes the latest brief.
 */
class DailyBriefRecorder
{
    /**
     * @param  array<string, mixed>  $requestPayload
     */
    public function start(
        int $tenantId,
        string $closingDate,
        array $requestPayload,
        string $triggerType = DailyBriefApiCall::TRIGGER_MANUAL,
    ): DailyBriefApiCall {
        return DailyBriefApiCall::query()->create([
            'tenant_id' => $tenantId,
            'trigger_type' => $triggerType,
            'closing_date' => $closingDate,
            'request_payload' => $requestPayload,
            'started_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $payload
     */
    public function finish(
        DailyBriefApiCall $call,
        bool $success,
        ?int $statusCode = null,
        ?string $errorMessage = null,
        ?array $payload = null,
    ): ?DailyBrief {
        $brief = $success && $payload !== null ? $this->parse($payload) : null;

        if ($success && $brief === null) {
            $success = false;
            $errorMessage ??= 'The AI Engine did not return a brief.';
        }

        return DB::transaction(function () use ($call, $success, $statusCode, $errorMessage, $payload, $brief): ?DailyBrief {
            $call->update([
                'success' => $success,
                'status_code' => $statusCode,
                'error_message' => $errorMessage,
                'response_payload' => $payload,
                'completed_at' => now(),
            ]);

            if ($brief === null) {
                return null;
            }

            $row = DailyBrief::query()->create([
                'daily_brief_api_call_id' => $call->id,
                'tenant_id' => $call->tenant_id,
                'closing_date' => $call->closing_date,
                'headline' => $brief['headline'],
            ]);

            foreach ($brief['items'] as $position => $item) {
                $row->items()->create([...$item, 'position' => $position]);
            }

            return $row->load('items');
        });
    }

    /**
     * The engine's DailyBriefResponse: a headline and items of text, status
     * and context. Null when the reply is not that shape.
     *
     * @param  array<string, mixed>  $payload
     * @return array{headline: string, items: list<array{text: string, status: BriefItemStatus, context: string}>}|null
     */
    private function parse(array $payload): ?array
    {
        $headline = $payload['headline'] ?? null;
        $items = $payload['items'] ?? null;

        if (! is_string($headline) || $headline === '' || ! is_array($items) || ! array_is_list($items)) {
            return null;
        }

        $parsed = [];

        foreach ($items as $item) {
            $text = is_array($item) ? ($item['text'] ?? null) : null;
            $status = is_array($item) && is_string($item['status'] ?? null) ? $this->status($item['status']) : null;
            $context = is_array($item) ? ($item['context'] ?? null) : null;

            if (! is_string($text) || $text === '' || $status === null || ! is_string($context)) {
                return null;
            }

            $parsed[] = ['text' => $text, 'status' => $status, 'context' => $context];
        }

        return ['headline' => $headline, 'items' => $parsed];
    }

    private function status(string $value): ?BriefItemStatus
    {
        return BriefItemStatus::tryFrom($value === 'Favourable' ? 'Favorable' : $value);
    }
}
