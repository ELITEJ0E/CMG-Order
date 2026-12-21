<?php

namespace App\Services\AiEngine;

use App\Data\Ask\AskAnswerData;

readonly class AiEngineChatResult
{
    public const STATUS_ANSWER = 'answer';

    public const STATUS_NEEDS_CLARIFICATION = 'needs_clarification';

    public const STATUS_ERROR = 'error';

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $requestPayload
     */
    public function __construct(
        public string $answer,
        public string $status,
        public array $payload,
        public array $requestPayload,
        public string $responseBody,
        public ?string $conversationId = null,
        public ?string $bearerToken = null,
        /** The engine's structured answer (`answer`), when it sends one. */
        public ?AskAnswerData $structured = null,
    ) {}
}
