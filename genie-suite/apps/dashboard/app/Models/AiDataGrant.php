<?php

namespace App\Models;

use Genie\Auth\Access\Entitlement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;

/**
 * One data grant (ADR-042): the AI Engine's leave to read one Tenant's
 * cards from /api/ai/v1, issued by App\Services\AiData\AiDataGrants for one
 * Question or one Daily Brief, or by hand with `ai:grant` for the AI Engine to
 * test with. Only the token's hash is stored.
 */
class AiDataGrant extends Model
{
    use Prunable;

    protected $fillable = [
        'token_hash',
        'tenant_id',
        'user_id',
        'chatbot_api_call_id',
        'daily_brief_api_call_id',
        'entitlements',
        'expires_at',
        'revoked_at',
    ];

    protected $casts = [
        'tenant_id' => 'integer',
        'user_id' => 'integer',
        'chatbot_api_call_id' => 'integer',
        'daily_brief_api_call_id' => 'integer',
        'entitlements' => 'array',
        'expires_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    /** Whether the Tenant's plan had the CDP when the grant was issued, so its Members and Rewards cards are read. */
    public function hasCdp(): bool
    {
        return in_array(Entitlement::Cdp->value, $this->entitlements ?? [], true);
    }

    /**
     * Expired a day ago: kept that long only to answer what a grant was.
     *
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return static::query()->where('expires_at', '<', now()->subDay());
    }
}
