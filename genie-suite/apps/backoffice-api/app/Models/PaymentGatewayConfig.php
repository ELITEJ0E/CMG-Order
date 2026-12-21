<?php

declare(strict_types=1);

namespace App\Models;

use Genie\Shared\Payments\PaymentProvider;
use Genie\Shared\Support\CredentialVault;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Payment gateway settings for a business (store_id null) or one store
 * (`payment_gateway_configs`, migrated by the API). See the migration for the
 * inherit rules. `credentials` is encrypted; use credentialsFor() to read.
 */
#[Fillable(['business_id', 'store_id', 'inherits', 'provider', 'environment', 'credentials', 'updated_by'])]
class PaymentGatewayConfig extends Model
{
    public const ENV_SANDBOX = 'sandbox';
    public const ENV_PRODUCTION = 'production';

    protected $table = 'payment_gateway_configs';

    protected $hidden = ['credentials'];

    protected function casts(): array
    {
        return ['inherits' => 'boolean'];
    }

    /**
     * @return BelongsTo<Business, $this>
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function paymentProvider(): ?PaymentProvider
    {
        return PaymentProvider::tryFrom((string) $this->provider);
    }

    public static function vault(): CredentialVault
    {
        return new CredentialVault((string) config('services.genie_payments.key'));
    }

    /**
     * All saved details, per provider.
     *
     * @return array<string, array<string, string>>
     */
    public function allCredentials(): array
    {
        return self::vault()->decrypt($this->credentials);
    }

    /**
     * Saved details for one provider (defaults to the selected one).
     *
     * @return array<string, string>
     */
    public function credentialsFor(?PaymentProvider $provider = null): array
    {
        $provider ??= $this->paymentProvider();

        return $provider ? (array) ($this->allCredentials()[$provider->value] ?? []) : [];
    }

    /** Provider chosen and every required field filled in. */
    public function isComplete(): bool
    {
        $provider = $this->paymentProvider();
        if ($provider === null) {
            return false;
        }
        $saved = $this->credentialsFor($provider);
        foreach ($provider->fields() as $field) {
            if ($field['required'] && trim((string) ($saved[$field['key']] ?? '')) === '') {
                return false;
            }
        }

        return true;
    }

    /**
     * The gateway a store actually uses: its own settings, or the business
     * default when it inherits (or has none). Null = nothing set up.
     */
    public static function effectiveFor(int $businessId, ?int $storeId): ?self
    {
        $rows = self::query()
            ->where('business_id', $businessId)
            ->where(fn ($q) => $q->whereNull('store_id')->when($storeId, fn ($q) => $q->orWhere('store_id', $storeId)))
            ->get();

        $own = $storeId ? $rows->firstWhere('store_id', $storeId) : null;
        if ($own && ! $own->inherits) {
            return $own;
        }

        return $rows->firstWhere('store_id', null);
    }
}
