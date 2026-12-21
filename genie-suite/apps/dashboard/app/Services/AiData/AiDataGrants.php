<?php

namespace App\Services\AiData;

use App\Models\AiDataGrant;
use App\Models\ChatbotApiCall;
use App\Models\DailyBriefApiCall;
use Carbon\CarbonInterface;

/**
 * Issues and checks data grants (ADR-042). A grant is a random token the AI
 * Engine sends back as its bearer when it reads /api/ai/v1; it names one
 * Tenant, so the AI Engine never chooses whose data it reads.
 */
final class AiDataGrants
{
    /** The longest a grant issued by hand reads: a day. */
    public const MAX_BY_HAND_MINUTES = 24 * 60;

    /**
     * @param  ChatbotApiCall|DailyBriefApiCall  $call  the Question's or Daily Brief's call the grant serves
     * @param  list<string>  $entitlements  held by whoever sent the Question, read now
     * @return string the token: shown here once, stored only as its hash
     */
    public function issue(
        ChatbotApiCall|DailyBriefApiCall $call,
        int $tenantId,
        ?int $userId,
        array $entitlements,
        CarbonInterface $expiresAt,
    ): string {
        return $this->create($call, $tenantId, $userId, $entitlements, $expiresAt);
    }

    /**
     * A grant for no call, issued by hand (`ai:grant`, or the button on the docs page) so the AI Engine can test its
     * card client without Laravel calling it.
     *
     * @param  list<string>  $entitlements
     * @param  ?int  $userId  who pressed the docs page's button; the command has no user
     * @return string the token: shown here once, stored only as its hash
     */
    public function issueByHand(int $tenantId, array $entitlements, CarbonInterface $expiresAt, ?int $userId = null): string
    {
        return $this->create(null, $tenantId, $userId, $entitlements, $expiresAt);
    }

    /**
     * Runs one call to the AI Engine with a grant for its Tenant, once ai_engine.data_api.send_grant is on: issued
     * now, it outlives the call's own timeout by a minute, and is revoked when the call ends, however it ends. Off,
     * `$send` gets null and nothing is issued.
     *
     * @template T
     *
     * @param  list<string>  $entitlements  the plan of whoever started the call, read when they did
     * @param  callable(?string): T  $send  makes the call, with the grant to put in its body
     * @return T
     */
    public function during(
        ChatbotApiCall|DailyBriefApiCall $call,
        int $tenantId,
        ?int $userId,
        array $entitlements,
        int $timeoutSeconds,
        callable $send,
    ): mixed {
        if (! config('ai_engine.data_api.send_grant')) {
            return $send(null);
        }

        $token = $this->issue($call, $tenantId, $userId, $entitlements, now()->addSeconds($timeoutSeconds + 60));

        try {
            return $send($token);
        } finally {
            $this->revoke($token);
        }
    }

    /** The live grant a token names: null when it is unknown, expired or revoked. */
    public function find(string $token): ?AiDataGrant
    {
        return AiDataGrant::query()
            ->where('token_hash', self::hash($token))
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->first();
    }

    /** Ends a grant before it expires: once its call is answered. */
    public function revoke(string $token): void
    {
        AiDataGrant::query()
            ->where('token_hash', self::hash($token))
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);
    }

    /**
     * @param  list<string>  $entitlements
     */
    private function create(
        ChatbotApiCall|DailyBriefApiCall|null $call,
        int $tenantId,
        ?int $userId,
        array $entitlements,
        CarbonInterface $expiresAt,
    ): string {
        $token = bin2hex(random_bytes(32));

        AiDataGrant::query()->create([
            'token_hash' => self::hash($token),
            'tenant_id' => $tenantId,
            'user_id' => $userId,
            'chatbot_api_call_id' => $call instanceof ChatbotApiCall ? $call->id : null,
            'daily_brief_api_call_id' => $call instanceof DailyBriefApiCall ? $call->id : null,
            'entitlements' => array_values($entitlements),
            'expires_at' => $expiresAt,
        ]);

        return $token;
    }

    private static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
