<?php

namespace App\Exceptions;

use Exception;

class AiEngineException extends Exception
{
    /**
     * @param  array<string, mixed>|null  $requestPayload
     */
    public function __construct(
        string $message = '',
        int $code = 0,
        ?\Throwable $previous = null,
        public readonly ?int $statusCode = null,
        public readonly ?array $requestPayload = null,
        public readonly ?string $responseBody = null,
        public readonly ?string $bearerToken = null,
    ) {
        parent::__construct($message, $code, $previous);
    }

    public static function notConfigured(): self
    {
        return new self('AI Engine is not configured.');
    }

    /**
     * @param  array<string, mixed>|null  $requestPayload
     */
    public static function requestFailed(int $status, ?string $body = null, ?array $requestPayload = null, ?string $bearerToken = null): self
    {
        $message = "AI Engine request failed with status {$status}.";

        if ($body !== null && $body !== '') {
            $message .= ' '.$body;
        }

        return new self($message, statusCode: $status, requestPayload: $requestPayload, responseBody: $body, bearerToken: $bearerToken);
    }

    public static function tenantRequired(): self
    {
        return new self('A tenant context is required for AI Engine chat.');
    }
}
