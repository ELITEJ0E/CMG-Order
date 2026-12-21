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
 * Portal-side view of the shared `businesses` table (owned/migrated by the API,
 * readable here because all apps share the `mini_app` database).
 *
 * The portal reads/updates businesses directly via Eloquent — it is the trusted
 * back office and does not go through the API.
 */
#[Fillable(['owner_id', 'name', 'slug', 'status', 'currency', 'email', 'phone', 'address', 'description', 'points_earn_rate', 'points_earn_when_redeeming'])]
class Business extends Model
{
    use SoftDeletes;

    public const STATUS_ACTIVE = 'active';
    public const STATUS_SUSPENDED = 'suspended';

    protected $table = 'businesses';

    /**
     * Route-model binding uses the public slug, matching mini program URLs.
     */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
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

    /**
     * @return HasMany<Menu, $this>
     */
    public function menus(): HasMany
    {
        return $this->hasMany(Menu::class);
    }

    /**
     * Its mini program orders (the API stores them).
     *
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }
}
