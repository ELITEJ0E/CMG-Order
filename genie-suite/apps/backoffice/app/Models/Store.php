<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A physical store belonging to a business. Soft-deleted. `code` is unique per
 * business. Service types + their per-day hours live in related tables.
 */
#[Fillable([
    'business_id', 'store_id', 'code', 'name', 'address', 'phone_no', 'longitude', 'latitude',
    'image', 'tier', 'status', 'receive_order',
    'tax_1_applicable', 'tax_2_applicable', 'tax_3_applicable',
    'tax_1', 'tax_2', 'tax_3', 'currency', 'created_by',
])]
class Store extends Model
{
    use SoftDeletes;

    protected $table = 'stores';

    protected function casts(): array
    {
        return [
            'tier' => 'integer',
            'status' => 'boolean',
            'receive_order' => 'boolean',
            'tax_1_applicable' => 'boolean',
            'tax_2_applicable' => 'boolean',
            'tax_3_applicable' => 'boolean',
            'tax_1' => 'decimal:4',
            'tax_2' => 'decimal:4',
            'tax_3' => 'decimal:4',
            'longitude' => 'decimal:7',
            'latitude' => 'decimal:7',
        ];
    }

    /**
     * Effective currency — inherited from the business (stores no longer set
     * their own). Falls back to MYR.
     */
    public function currency(): string
    {
        return $this->business?->currency ?? 'MYR';
    }

    /**
     * @return BelongsTo<Business, $this>
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * @return HasMany<StoreServiceType, $this>
     */
    public function serviceTypes(): HasMany
    {
        return $this->hasMany(StoreServiceType::class);
    }

    /**
     * @return HasMany<StoreServiceHour, $this>
     */
    public function serviceHours(): HasMany
    {
        return $this->hasMany(StoreServiceHour::class);
    }

    /**
     * Payment channels switched on/off for this store (narrows the business list).
     *
     * @return HasMany<StorePaymentChannel, $this>
     */
    public function paymentChannels(): HasMany
    {
        return $this->hasMany(StorePaymentChannel::class);
    }
}
