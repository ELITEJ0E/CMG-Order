<?php

namespace App\Services\AiEngine;

use App\Data\Ask\AskAnswerData;
use App\Exceptions\AiEngineException;
use App\Services\Dashboard\DashboardFilters;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Psr\Http\Message\StreamInterface;

class AiEngineClient
{
    public function __construct(
        private readonly AiEngineBearer $bearer,
    ) {}

    /**
     * @param  list<array{role: string, content: string}>  $messages
     * @param  callable(string): void  $onDelta
     * @param  string|null  $dataGrant  sent as `data_grant`, never kept in the request payload recorded
     *
     * @throws AiEngineException
     */
    public function streamChat(
        string $message,
        array $messages,
        DashboardFilters $filters,
        callable $onDelta,
        ?string $conversationId = null,
        ?int $userId = null,
        ?BriefAttachment $attachment = null,
        ?string $dataGrant = null,
    ): AiEngineChatResult {
        [$url, $requestPayload, $bearerToken] = $this->prepareRequest($message, $filters, $conversationId, $userId, $attachment);

        try {
            $response = Http::timeout((int) config('ai_engine.chat.timeout', 120))
                ->withToken($bearerToken)
                ->withHeaders(['Accept' => 'text/event-stream'])
                ->withOptions(['stream' => true])
                ->post($url, $dataGrant !== null ? [...$requestPayload, 'data_grant' => $dataGrant] : $requestPayload);
        } catch (ConnectionException $exception) {
            Log::warning('AI Engine connection failed', [
                'message' => $exception->getMessage(),
            ]);

            throw new AiEngineException(
                'Unable to reach AI Engine.',
                previous: $exception,
                requestPayload: $requestPayload,
                bearerToken: $bearerToken,
            );
        }

        if ($response->failed()) {
            Log::warning('AI Engine request failed', [
                'status' => $response->status(),
            ]);

            throw AiEngineException::requestFailed($response->status(), $this->responseBody($response), $requestPayload, $bearerToken);
        }

        $contentType = strtolower((string) $response->header('Content-Type'));

        if (! str_contains($contentType, 'text/event-stream')) {
            return $this->parseJsonChatResult(
                $response,
                $requestPayload,
                $bearerToken,
                $onDelta,
            );
        }

        return $this->parseSseChatResult(
            $response->toPsrResponse()->getBody(),
            $requestPayload,
            $bearerToken,
            $onDelta,
        );
    }

    /**
     * @param  list<array{role: string, content: string}>  $messages
     *
     * @throws AiEngineException
     */
    public function completeChat(
        string $message,
        array $messages,
        DashboardFilters $filters,
        ?string $conversationId = null,
        ?int $userId = null,
        ?BriefAttachment $attachment = null,
        ?string $dataGrant = null,
    ): AiEngineChatResult {
        return $this->streamChat(
            $message,
            $messages,
            $filters,
            onDelta: static function (): void {},
            conversationId: $conversationId,
            userId: $userId,
            attachment: $attachment,
            dataGrant: $dataGrant,
        );
    }

    /**
     * Validates that the agent is reachable and the request has enough context to send, without
     * making a request. Used both before dispatching a chat job and inside completeChat() itself.
     *
     * @throws AiEngineException
     */
    public function assertConfigured(DashboardFilters $filters): void
    {
        $baseUrl = config('ai_engine.base_url');

        if (! is_string($baseUrl) || $baseUrl === '') {
            throw AiEngineException::notConfigured();
        }

        if ($filters->tenantId() === null) {
            throw AiEngineException::tenantRequired();
        }

        $signingSecret = config('ai_engine.tenant_bearer.signing_secret');

        if (! is_string($signingSecret) || $signingSecret === '') {
            throw AiEngineException::notConfigured();
        }
    }

    /**
     * @return array{0: string, 1: array<string, mixed>, 2: string}
     *
     * @throws AiEngineException
     */
    private function prepareRequest(
        string $message,
        DashboardFilters $filters,
        ?string $conversationId,
        ?int $userId,
        ?BriefAttachment $attachment,
    ): array {
        $this->assertConfigured($filters);

        $baseUrl = (string) config('ai_engine.base_url');
        $chatPath = (string) config('ai_engine.chat.path', '/ask');
        $url = rtrim($baseUrl, '/').'/'.ltrim($chatPath, '/');

        $requestPayload = [
            'question' => $message,
            'filters' => $this->filtersPayload($filters),
        ];

        if ($conversationId !== null && $conversationId !== '') {
            $requestPayload['conversation_id'] = $conversationId;
        }

        if ($attachment !== null) {
            $requestPayload['attachment'] = $attachment->toPayload();
        }

        $bearerToken = $this->bearer->mint($filters, $userId);

        return [$url, $requestPayload, $bearerToken];
    }

    /**
     * @param  array<string, mixed>  $requestPayload
     * @param  callable(string): void  $onDelta
     *
     * @throws AiEngineException
     */
    private function parseJsonChatResult(
        Response $response,
        array $requestPayload,
        string $bearerToken,
        callable $onDelta,
    ): AiEngineChatResult {
        $responseBody = $this->responseBody($response);
        $payload = json_decode($responseBody, true);

        if (! is_array($payload)) {
            throw new AiEngineException(
                'The AI Engine returned an invalid response.',
                requestPayload: $requestPayload,
                responseBody: $responseBody,
                bearerToken: $bearerToken,
            );
        }

        $result = $this->resultFromPayload($payload, $requestPayload, $responseBody, $bearerToken);

        if ($result->answer !== '') {
            $onDelta($result->answer);
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $requestPayload
     * @param  callable(string): void  $onDelta
     *
     * @throws AiEngineException
     */
    private function parseSseChatResult(
        StreamInterface $body,
        array $requestPayload,
        string $bearerToken,
        callable $onDelta,
    ): AiEngineChatResult {
        $parser = new AiEngineSseParser;
        $accumulated = '';
        $status = AiEngineChatResult::STATUS_ANSWER;
        $conversationId = null;
        $answer = null;
        $responseBody = '';

        $processEvents = function (array $events) use (
            &$accumulated,
            &$status,
            &$conversationId,
            &$answer,
            $onDelta,
            $requestPayload,
            $bearerToken,
            &$responseBody,
        ): void {
            foreach ($events as $event) {
                $eventName = $event['event'];
                $data = $event['data'];

                if ($data === '[DONE]') {
                    continue;
                }

                $payload = $this->decodeEventPayload($data);

                if ($payload !== null && isset($payload['type']) && is_string($payload['type'])) {
                    $eventName = $payload['type'];
                }

                // The structured answer rides on whichever event carries it (message_end, as JSON's `answer`).
                if (is_array($payload['answer'] ?? null)) {
                    $answer = $payload['answer'];
                }

                match ($eventName) {
                    'message_start' => $this->applyConversationId($payload, $conversationId),
                    'token' => $this->appendToken($payload, $data, $accumulated, $onDelta),
                    'status' => $this->applyStatus($payload, $status),
                    'message_end' => $this->applyMessageEnd($payload, $status, $conversationId),
                    'error' => throw $this->streamError($payload, $requestPayload, $responseBody, $bearerToken),
                    default => null,
                };
            }
        };

        while (! $body->eof()) {
            $chunk = $body->read(8192);

            if ($chunk === '') {
                continue;
            }

            $responseBody .= $chunk;
            $processEvents($parser->feed($chunk));
        }

        $processEvents($parser->finish());

        $structured = AskAnswerData::parseEngine($answer);

        if ($accumulated === '' && $structured !== null) {
            $accumulated = $structured->plainText();
        }

        if ($accumulated === '') {
            throw new AiEngineException(
                'The AI Engine returned an empty answer.',
                requestPayload: $requestPayload,
                responseBody: $responseBody,
                bearerToken: $bearerToken,
            );
        }

        return new AiEngineChatResult(
            answer: $accumulated,
            status: $status,
            payload: [
                'status' => $status,
                'text' => $status === AiEngineChatResult::STATUS_NEEDS_CLARIFICATION ? null : $accumulated,
                'question' => $status === AiEngineChatResult::STATUS_NEEDS_CLARIFICATION ? $accumulated : null,
                'conversation_id' => $conversationId,
                'answer' => $answer,
            ],
            requestPayload: $requestPayload,
            responseBody: $responseBody,
            conversationId: $conversationId,
            bearerToken: $bearerToken,
            structured: $structured,
        );
    }

    /**
     * @param  array<string, mixed>|null  $payload
     *
     * @throws AiEngineException
     */
    private function streamError(
        ?array $payload,
        array $requestPayload,
        string $responseBody,
        string $bearerToken,
    ): AiEngineException {
        $message = $payload['message'] ?? null;

        return new AiEngineException(
            is_string($message) && $message !== '' ? $message : 'AI Engine returned an error.',
            requestPayload: $requestPayload,
            responseBody: $responseBody,
            bearerToken: $bearerToken,
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws AiEngineException
     */
    private function resultFromPayload(
        array $payload,
        array $requestPayload,
        string $responseBody,
        string $bearerToken,
    ): AiEngineChatResult {
        $status = $payload['status'] ?? null;
        $status = is_string($status) && $status !== '' ? $status : AiEngineChatResult::STATUS_ANSWER;

        if ($status === AiEngineChatResult::STATUS_ERROR) {
            $errorMessage = $payload['message'] ?? null;

            throw new AiEngineException(
                is_string($errorMessage) && $errorMessage !== '' ? $errorMessage : 'AI Engine returned an error.',
                requestPayload: $requestPayload,
                responseBody: $responseBody,
                bearerToken: $bearerToken,
            );
        }

        $structured = AskAnswerData::parseEngine($payload['answer'] ?? null);
        $answerKey = $status === AiEngineChatResult::STATUS_NEEDS_CLARIFICATION ? 'question' : 'text';
        $answer = $payload[$answerKey] ?? null;

        // A card comes with no flat text: its Point and reasons stand in.
        if ((! is_string($answer) || $answer === '') && $structured !== null) {
            $answer = $structured->plainText();
        }

        if (! is_string($answer) || $answer === '') {
            throw new AiEngineException(
                'The AI Engine returned an empty answer.',
                requestPayload: $requestPayload,
                responseBody: $responseBody,
                bearerToken: $bearerToken,
            );
        }

        $responseConversationId = $payload['conversation_id'] ?? null;

        return new AiEngineChatResult(
            answer: $answer,
            status: $status,
            payload: $payload,
            requestPayload: $requestPayload,
            responseBody: $responseBody,
            conversationId: is_string($responseConversationId) && $responseConversationId !== '' ? $responseConversationId : null,
            bearerToken: $bearerToken,
            structured: $structured,
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decodeEventPayload(string $data): ?array
    {
        if ($data === '' || $data === '[DONE]') {
            return null;
        }

        $decoded = json_decode($data, true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @param  array<string, mixed>|null  $payload
     */
    private function applyConversationId(?array $payload, ?string &$conversationId): void
    {
        $value = $payload['conversation_id'] ?? null;

        if (is_string($value) && $value !== '') {
            $conversationId = $value;
        }
    }

    /**
     * @param  array<string, mixed>|null  $payload
     */
    private function appendToken(?array $payload, string $rawData, string &$accumulated, callable $onDelta): void
    {
        if ($payload !== null && isset($payload['content']) && is_string($payload['content'])) {
            $accumulated .= $payload['content'];
        } elseif ($payload === null && $rawData !== '' && $rawData !== '[DONE]') {
            $accumulated .= $rawData;
        }

        if ($accumulated !== '') {
            $onDelta($accumulated);
        }
    }

    /**
     * @param  array<string, mixed>|null  $payload
     */
    private function applyStatus(?array $payload, string &$status): void
    {
        $value = $payload['status'] ?? null;

        if (is_string($value) && $value !== '') {
            $status = $value;
        }
    }

    /**
     * @param  array<string, mixed>|null  $payload
     */
    private function applyMessageEnd(?array $payload, string &$status, ?string &$conversationId): void
    {
        $this->applyConversationId($payload, $conversationId);
        $this->applyStatus($payload, $status);
    }

    private function responseBody(Response $response): string
    {
        return (string) $response->body();
    }

    /**
     * @return array<string, mixed>
     */
    private function filtersPayload(DashboardFilters $filters): array
    {
        $payload = [
            'period' => [
                'start' => $filters->startDate,
                'end' => $filters->endDate,
            ],
            'default_categories' => [],
        ];

        if ($filters->compareStartDate !== null && $filters->compareEndDate !== null) {
            $payload['compare_period'] = [
                'start' => $filters->compareStartDate,
                'end' => $filters->compareEndDate,
            ];
        }

        if ($filters->outlets !== []) {
            $payload['outlets'] = $filters->outlets;
        }

        if ($filters->channels !== []) {
            $payload['channels'] = $filters->channels;
        }

        return $payload;
    }
}
