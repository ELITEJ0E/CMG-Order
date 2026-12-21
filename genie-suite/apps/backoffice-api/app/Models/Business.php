<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A business (tenant). Its `slug` is the public identifier used in mini program
 * URLs: mini.<domain>/{slug}/{version}/...
 *
 * `slug` is unique and immutable-ish (changing it breaks existing mini URLs), so
 * it is validated for uniqueness at creation time.
 *
 * `tenant_id` is the business's Tenant in Genie's CDP (null: not on the CDP),
 * unique. Only Genie staff set it, with `php artisan business:link-tenant`, so it
 * is not fillable. Read it through `App\Cdp\CdpClient::tenantFor()`.
 */
#[Fillable(['owner_id', 'name', 'slug', 'status', 'currency', 'email', 'phone', 'address', 'description', 'points_earn_rate', 'points_earn_when_redeeming'])]
class Business extends Model
{
    use SoftDeletes;

    public const STATUS_ACTIVE = 'active';
    public const STATUS_SUSPENDED = 'suspended';

    /**
     * Route-model binding uses the slug (the public id), not the numeric id.
     */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * The owner account that created this business.
     *
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * @return HasMany<Store, $this>
     */
    public function stores(): HasMany
    {
        return $this->hasMany(Store::class);
    }

    /**
     * The active store a mini program URL names, by its `store_id` or `code`, or
     * the first active store when none is named.
     */
    public function storeFor(?string $ref): ?Store
    {
        $query = $this->stores()->where('status', true);

        if ($ref !== null && $ref !== '') {
            return (clone $query)->where('store_id', $ref)->first()
                ?? (clone $query)->where('code', $ref)->first();
        }

        return $query->orderBy('id')->first();
    }

    /**
     * @return HasOne<MiniConfig, $this>
     */
    public function miniConfig(): HasOne
    {
        return $this->hasOne(MiniConfig::class);
    }

    /**
     * Service types this business supports (the allowed set for its stores).
     *
     * @return HasMany<BusinessServiceType, $this>
     */
    public function serviceTypes(): HasMany
    {
        return $this->hasMany(BusinessServiceType::class);
    }

    /**
     * Policy pages (Terms, Privacy, Refund, Shipping) — content or external URL.
     *
     * @return HasMany<BusinessPolicy, $this>
     */
    public function policies(): HasMany
    {
        return $this->hasMany(BusinessPolicy::class);
    }

    /**
     * Payment channels the owner switched on/off (Settings → Payment Channels).
     * Channels without a row use PaymentChannel::defaultEnabled().
     *
     * @return HasMany<BusinessPaymentChannel, $this>
     */
    public function paymentChannels(): HasMany
    {
        return $this->hasMany(BusinessPaymentChannel::class);
    }

    /**
     * Payment gateway settings: the business default (store_id null) and per-store rows.
     *
     * @return HasMany<PaymentGatewayConfig, $this>
     */
    public function paymentGateways(): HasMany
    {
        return $this->hasMany(PaymentGatewayConfig::class);
    }
}
