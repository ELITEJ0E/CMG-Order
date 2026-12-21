<?php

namespace App\Services\AiData;

/**
 * A Mask Token: how an outlet or product reaches the AI Engine in place of
 * its name (ADR-042). `{kind}_` and the first 12 hex of an HMAC-SHA256 over
 * `{tenant}|{kind}|{id}`, so a token is stable for the entity, says nothing
 * about it, and belongs to one Tenant: the same source id in another Tenant
 * has another token.
 */
final class MaskToken
{
    private const HEX_LENGTH = 12;

    public function __construct(
        #[\SensitiveParameter] private readonly string $key,
    ) {}

    public function for(int $tenantId, EntityKind $kind, string $id): string
    {
        $digest = hash_hmac('sha256', "{$tenantId}|{$kind->value}|{$id}", $this->key);

        return $kind->value.'_'.substr($digest, 0, self::HEX_LENGTH);
    }

    /** The JSON Schema pattern every token of `$kind` matches. */
    public static function pattern(EntityKind $kind): string
    {
        return sprintf('^%s_[0-9a-f]{%d}$', $kind->value, self::HEX_LENGTH);
    }
}
